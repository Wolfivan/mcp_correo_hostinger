<?php

declare(strict_types=1);

namespace McpCorreo\Envios;

use McpCorreo\Almacen\BaseDatos;
use McpCorreo\Almacen\Registro;
use McpCorreo\Buzon\Borrador;

/**
 * Cola de envíos con aprobación humana.
 *   pendiente → (una persona aprueba) → aprobado → (dentro de los límites) → enviado
 *   pendiente → rechazado      aprobado → fallido (3 intentos)      aprobado → bloqueado (se dio de baja)
 * Claude solo puede crear solicitudes pendientes; nunca aprueba ni envía.
 */
final class ColaEnvios
{
    private const MAX_INTENTOS = 3;

    public function __construct(
        private readonly BaseDatos $bd,
        private readonly Registro $registro,
        private readonly Bajas $bajas,
        private readonly Enviador $enviador,
        private readonly int $limiteHora,
        private readonly int $limiteDia,
        private readonly string $pieTexto,
    ) {
    }

    public function solicitar(Borrador $borrador, ?string $plantilla, string $actor, \DateTimeImmutable $ahora): int
    {
        if (count($borrador->para) !== 1) {
            throw new EnvioRechazado('Cada envío lleva un solo destinatario.');
        }
        if ($this->bajas->estaDadoDeBaja($borrador->para[0])) {
            throw new EnvioRechazado('Ese destinatario pidió no recibir más correos.');
        }
        $f = \McpCorreo\Almacen\Fecha::utc($ahora);
        $this->bd->pdo->prepare(
            'INSERT INTO envios (creado, actualizado, estado, para, asunto, texto, html, plantilla, remitente) VALUES (?, ?, \'pendiente\', ?, ?, ?, ?, ?, ?)'
        )->execute([$f, $f, $borrador->para[0], $borrador->asunto, $borrador->cuerpoTexto, $borrador->cuerpoHtml, $plantilla, $borrador->nombreRemitente]);
        $id = (int) $this->bd->pdo->lastInsertId();
        $this->registro->anotar('solicitud', $actor, $id, $borrador->para[0], $ahora);
        return $id;
    }

    public function aprobar(int $id, string $actor, \DateTimeImmutable $ahora): void
    {
        $this->cambiarEstado($id, 'pendiente', 'aprobado', $actor, $ahora);
    }

    public function rechazar(int $id, string $actor, \DateTimeImmutable $ahora): void
    {
        $this->cambiarEstado($id, 'pendiente', 'rechazado', $actor, $ahora);
    }

    /** @return array<string, mixed>|null */
    public function obtener(int $id): ?array
    {
        $st = $this->bd->pdo->prepare('SELECT * FROM envios WHERE id = ?');
        $st->execute([$id]);
        $fila = $st->fetch();
        return $fila === false ? null : $fila;
    }

    /** @return list<array<string, mixed>> */
    public function listar(?string $estado, int $limite): array
    {
        if ($estado === null) {
            $st = $this->bd->pdo->prepare('SELECT * FROM envios ORDER BY id DESC LIMIT ?');
            $st->execute([$limite]);
        } else {
            $st = $this->bd->pdo->prepare('SELECT * FROM envios WHERE estado = ? ORDER BY id ASC LIMIT ?');
            $st->execute([$estado, $limite]);
        }
        return $st->fetchAll();
    }

    /** @return array{hora: int, dia: int} envíos que aún caben */
    public function cupo(\DateTimeImmutable $ahora): array
    {
        return [
            'hora' => max(0, $this->limiteHora - $this->enviadosDesde($ahora->modify('-1 hour'))),
            'dia' => max(0, $this->limiteDia - $this->enviadosDesde($ahora->modify('-24 hours'))),
        ];
    }

    /**
     * Envía los aprobados que caben en los límites. Lo llaman el panel al aprobar y el cron.
     * @return array{enviados: int, fallidos: int, bloqueados: int, en_espera: int}
     */
    public function procesar(\DateTimeImmutable $ahora): array
    {
        $resumen = ['enviados' => 0, 'fallidos' => 0, 'bloqueados' => 0, 'en_espera' => 0];
        $cupo = $this->cupo($ahora);
        $disponibles = min($cupo['hora'], $cupo['dia']);

        foreach ($this->listar('aprobado', 500) as $envio) {
            $id = (int) $envio['id'];
            if ($this->bajas->estaDadoDeBaja($envio['para'])) {
                $this->actualizar($id, 'bloqueado', $ahora);
                $this->registro->anotar('bloqueado_por_baja', 'sistema', $id, '', $ahora);
                $resumen['bloqueados']++;
                continue;
            }
            if ($disponibles <= 0) {
                $resumen['en_espera']++;
                continue;
            }
            try {
                [$borrador, $cabeceras] = $this->conPie($envio);
                $this->enviador->enviar($borrador, $cabeceras);
                $this->bd->pdo->prepare("UPDATE envios SET estado = 'enviado', enviado = ?, actualizado = ? WHERE id = ?")
                    ->execute([\McpCorreo\Almacen\Fecha::utc($ahora), \McpCorreo\Almacen\Fecha::utc($ahora), $id]);
                $this->registro->anotar('enviado', 'sistema', $id, $envio['para'], $ahora);
                $resumen['enviados']++;
                $disponibles--;
            } catch (\RuntimeException $e) {
                $intentos = (int) $envio['intentos'] + 1;
                $estado = $intentos >= self::MAX_INTENTOS ? 'fallido' : 'aprobado';
                $this->bd->pdo->prepare('UPDATE envios SET estado = ?, intentos = ?, actualizado = ? WHERE id = ?')
                    ->execute([$estado, $intentos, \McpCorreo\Almacen\Fecha::utc($ahora), $id]);
                $this->registro->anotar('error_envio', 'sistema', $id, $e->getMessage(), $ahora);
                $resumen['fallidos']++;
            }
        }
        return $resumen;
    }

    /**
     * @param array<string, mixed> $envio
     * @return array{Borrador, array<string, string>}
     */
    private function conPie(array $envio): array
    {
        $enlace = $this->bajas->enlace($envio['para']);
        $pieTexto = "\n\n--\n{$this->pieTexto}\nSi no quieres recibir más correos: {$enlace}";
        $html = $envio['html'];
        if ($html !== null) {
            $pieHtml = '<p style="font-size:12px;color:#3D5961;margin-top:24px">'
                . htmlspecialchars($this->pieTexto, ENT_QUOTES, 'UTF-8')
                . '<br><a href="' . htmlspecialchars($enlace, ENT_QUOTES, 'UTF-8') . '" style="color:#14505C">Darme de baja</a></p>';
            $html = stripos($html, '</body>') !== false
                ? (string) preg_replace('~</body>~i', $pieHtml . '</body>', $html, 1)
                : $html . $pieHtml;
        }
        $borrador = new Borrador([$envio['para']], $envio['asunto'], $envio['texto'] . $pieTexto, $html, $envio['remitente'] ?? null);
        $cabeceras = [
            'List-Unsubscribe' => '<' . $enlace . '>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ];
        return [$borrador, $cabeceras];
    }

    private function cambiarEstado(int $id, string $desde, string $hacia, string $actor, \DateTimeImmutable $ahora): void
    {
        $st = $this->bd->pdo->prepare('UPDATE envios SET estado = ?, aprobado_por = ?, actualizado = ? WHERE id = ? AND estado = ?');
        $st->execute([$hacia, $actor, \McpCorreo\Almacen\Fecha::utc($ahora), $id, $desde]);
        if ($st->rowCount() !== 1) {
            throw new EnvioRechazado("El envío {$id} no está {$desde}.");
        }
        $this->registro->anotar($hacia, $actor, $id, '', $ahora);
    }

    private function actualizar(int $id, string $estado, \DateTimeImmutable $ahora): void
    {
        $this->bd->pdo->prepare('UPDATE envios SET estado = ?, actualizado = ? WHERE id = ?')
            ->execute([$estado, \McpCorreo\Almacen\Fecha::utc($ahora), $id]);
    }

    private function enviadosDesde(\DateTimeImmutable $desde): int
    {
        $st = $this->bd->pdo->prepare("SELECT COUNT(*) FROM envios WHERE estado = 'enviado' AND enviado > ?");
        $st->execute([\McpCorreo\Almacen\Fecha::utc($desde)]);
        return (int) $st->fetchColumn();
    }
}
