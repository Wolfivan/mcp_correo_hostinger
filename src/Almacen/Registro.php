<?php

declare(strict_types=1);

namespace McpCorreo\Almacen;

/** Bitácora de acciones: quién hizo qué y cuándo. Nunca guarda contenido de correos ni contraseñas. */
final class Registro
{
    public function __construct(private readonly BaseDatos $bd)
    {
    }

    public function anotar(string $accion, string $actor, ?int $envioId = null, string $detalle = '', ?\DateTimeImmutable $fecha = null): void
    {
        $this->bd->pdo->prepare('INSERT INTO registro (fecha, accion, actor, envio_id, detalle) VALUES (?, ?, ?, ?, ?)')
            ->execute([\McpCorreo\Almacen\Fecha::utc(($fecha ?? new \DateTimeImmutable())), $accion, $actor, $envioId, mb_substr($detalle, 0, 500)]);
    }

    /** @return list<array<string, mixed>> */
    public function ultimos(int $limite = 50): array
    {
        $st = $this->bd->pdo->prepare('SELECT * FROM registro ORDER BY id DESC LIMIT ?');
        $st->execute([$limite]);
        return $st->fetchAll();
    }
}
