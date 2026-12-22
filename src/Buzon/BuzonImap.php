<?php

declare(strict_types=1);

namespace McpCorreo\Buzon;

use McpCorreo\Config;
use McpCorreo\Plantillas\ImagenesIncrustadas;
use Webklex\PHPIMAP\Client;
use Webklex\PHPIMAP\ClientManager;
use Webklex\PHPIMAP\Message;

/**
 * Buzón real por IMAP (librería webklex/php-imap: no necesita la extensión imap de PHP).
 * Todos los datos de conexión vienen del .env; aquí no hay ningún valor fijo.
 */
final class BuzonImap implements BuzonInterface
{
    private ?Client $cliente = null;

    /** @param array<string, mixed> $conexion */
    public function __construct(
        private readonly array $conexion,
        private readonly string $carpetaBorradores,
        private readonly ArmadorMime $armador,
    ) {
    }

    public static function desdeConfig(Config $config): self
    {
        $cifrado = strtolower($config->texto('IMAP_CIFRADO'));
        if (!in_array($cifrado, ['ssl', 'tls'], true)) {
            throw new \RuntimeException('IMAP_CIFRADO debe ser ssl o tls.');
        }

        return new self(
            [
                'host' => $config->texto('IMAP_HOST'),
                'port' => $config->entero('IMAP_PUERTO', 993),
                'encryption' => $cifrado,
                'validate_cert' => true,
                'username' => $config->texto('CORREO_DIRECCION'),
                'password' => $config->texto('CORREO_CONTRASENA'),
                'protocol' => 'imap',
                'timeout' => $config->entero('IMAP_TIEMPO_ESPERA', 20),
            ],
            $config->texto('IMAP_CARPETA_BORRADORES'),
            new ArmadorMime(
                $config->texto('CORREO_DIRECCION'),
                $config->texto('CORREO_NOMBRE_REMITENTE', ''),
                ImagenesIncrustadas::desdeConfig($config),
            ),
        );
    }

    public function listar(string $carpeta, int $limite, bool $soloNoLeidos): array
    {
        return $this->conBuzon(function (Client $cliente) use ($carpeta, $limite, $soloNoLeidos): array {
            $consulta = $this->carpeta($cliente, $carpeta)->messages()
                ->setFetchBody(false)
                ->setFetchOrder('desc')
                ->limit($limite);
            $consulta = $soloNoLeidos ? $consulta->unseen() : $consulta->all();

            $correos = [];
            foreach ($consulta->get() as $mensaje) {
                $correos[] = $this->aCorreo($mensaje, false);
            }
            usort($correos, static fn (Correo $a, Correo $b): int => $b->fecha <=> $a->fecha);
            return $correos;
        });
    }

    public function leer(string $carpeta, int $uid): ?Correo
    {
        return $this->conBuzon(function (Client $cliente) use ($carpeta, $uid): ?Correo {
            $mensajes = $this->carpeta($cliente, $carpeta)->messages()->whereUid($uid)->get();
            $mensaje = $mensajes->first();
            return $mensaje instanceof Message ? $this->aCorreo($mensaje, true) : null;
        });
    }

    public function guardarBorrador(Borrador $borrador): string
    {
        $mime = $this->armador->armar($borrador);
        return $this->conBuzon(function (Client $cliente) use ($mime): string {
            $this->carpeta($cliente, $this->carpetaBorradores)->appendMessage($mime, ['\\Draft', '\\Seen']);
            return $this->carpetaBorradores;
        });
    }

    /**
     * @template T
     * @param callable(Client): T $accion
     * @return T
     */
    private function conBuzon(callable $accion): mixed
    {
        // Los avisos de PHP de la conexión (que pueden incluir el servidor) se vuelven excepciones controladas.
        set_error_handler(static function (int $nivel, string $mensaje): bool {
            throw new \ErrorException($mensaje, 0, $nivel);
        }, E_WARNING | E_NOTICE);
        try {
            if ($this->cliente === null) {
                $cliente = (new ClientManager())->make($this->conexion);
                $cliente->connect();
                $this->cliente = $cliente;
            }
            return $accion($this->cliente);
        } catch (BuzonNoDisponible $e) {
            throw $e;
        } catch (\Throwable $e) {
            // Nunca se propaga el mensaje original: podría incluir el usuario o el servidor.
            throw new BuzonNoDisponible('El buzón no respondió. Intenta de nuevo en unos minutos.', 0, $e);
        } finally {
            restore_error_handler();
        }
    }

    /**
     * Nombres de las carpetas del buzón, para configurar IMAP_CARPETA_BORRADORES.
     * @return list<string>
     */
    public function carpetas(): array
    {
        return $this->conBuzon(static function (Client $cliente): array {
            $rutas = [];
            foreach ($cliente->getFolders(false) as $carpeta) {
                $rutas[] = (string) $carpeta->path;
            }
            sort($rutas);
            return $rutas;
        });
    }

    private function carpeta(Client $cliente, string $ruta): \Webklex\PHPIMAP\Folder
    {
        $carpeta = $cliente->getFolderByPath($ruta, false, true);
        if ($carpeta === null) {
            throw new BuzonNoDisponible("La carpeta {$ruta} no existe en el buzón.");
        }
        return $carpeta;
    }

    private function aCorreo(Message $m, bool $conCuerpo): Correo
    {
        $remitente = $m->getFrom()->first();
        $cuerpo = '';
        $adjuntos = [];
        if ($conCuerpo) {
            $cuerpo = $m->hasTextBody() ? $m->getTextBody() : trim(html_entity_decode(strip_tags($m->getHTMLBody())));
            foreach ($m->getAttachments() as $adjunto) {
                $adjuntos[] = (string) $adjunto->getName();
            }
        }

        return new Correo(
            (int) $m->getUid(),
            $remitente !== null ? (string) $remitente->mail : '',
            (string) $m->getSubject()->toString(),
            \DateTimeImmutable::createFromInterface($m->getDate()->toDate()),
            $m->getFlags()->has('seen'),
            $cuerpo,
            $adjuntos,
        );
    }
}
