<?php

declare(strict_types=1);

namespace McpCorreo\Seguridad;

use McpCorreo\Almacen\BaseDatos;
use McpCorreo\Almacen\Fecha;
use McpCorreo\Almacen\Registro;

/**
 * Usuario y contraseña del dueño del conector (los del panel). Los usan el panel y la pantalla de OAuth.
 * La contraseña solo existe como hash de password_hash() en el .env. Tras 5 fallos en 15 minutos la IP espera.
 */
final class Acceso
{
    public const OK = 'ok';
    public const BLOQUEADO = 'bloqueado';
    public const INCORRECTO = 'incorrecto';
    private const MAX_INTENTOS = 5;

    public function __construct(
        private readonly BaseDatos $bd,
        private readonly Registro $registro,
        public readonly string $usuario,
        private readonly string $hashContrasena,
    ) {
        if ($usuario === '') {
            throw new \InvalidArgumentException('PANEL_USUARIO no puede estar vacío.');
        }
        if (!str_starts_with($hashContrasena, '$2y$') && !str_starts_with($hashContrasena, '$argon2')) {
            throw new \InvalidArgumentException('PANEL_CONTRASENA_HASH debe ser un hash de password_hash().');
        }
    }

    /** @return self::OK|self::BLOQUEADO|self::INCORRECTO */
    public function verificar(string $usuario, string $contrasena, bool $formularioValido, string $ip, string $donde, \DateTimeImmutable $ahora): string
    {
        $st = $this->bd->pdo->prepare('SELECT COUNT(*) FROM intentos_acceso WHERE ip = ? AND fecha > ?');
        $st->execute([$ip, Fecha::utc($ahora->modify('-15 minutes'))]);
        $fallidos = (int) $st->fetchColumn();
        // Cerrar la lectura: si queda abierta y otra petición escribe, la escritura siguiente falla (base bloqueada).
        $st->closeCursor();
        if ($fallidos >= self::MAX_INTENTOS) {
            return self::BLOQUEADO;
        }

        $ok = password_verify($contrasena, $this->hashContrasena);   // siempre se calcula, para no revelar tiempos
        if (!$formularioValido || !$ok || !hash_equals($this->usuario, $usuario)) {
            $this->bd->pdo->prepare('INSERT INTO intentos_acceso (ip, fecha) VALUES (?, ?)')->execute([$ip, Fecha::utc($ahora)]);
            $this->registro->anotar('acceso_fallido', $donde, null, $ip, $ahora);
            return self::INCORRECTO;
        }
        $this->registro->anotar('acceso', $this->usuario, null, "{$donde} {$ip}", $ahora);
        return self::OK;
    }
}
