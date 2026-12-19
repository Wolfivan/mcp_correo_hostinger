<?php

declare(strict_types=1);

namespace McpCorreo\Envios;

use McpCorreo\Almacen\BaseDatos;

/** Lista de personas que pidieron no recibir más correos, y los enlaces firmados para darse de baja. */
final class Bajas
{
    public function __construct(
        private readonly BaseDatos $bd,
        private readonly string $secreto,
        private readonly string $urlBase,
    ) {
        if (strlen($secreto) < 32) {
            throw new \InvalidArgumentException('BAJAS_SECRETO debe tener al menos 32 caracteres.');
        }
    }

    public function enlace(string $correo): string
    {
        $correo = strtolower($correo);
        return $this->urlBase . '?c=' . self::b64($correo) . '&t=' . $this->firma($correo);
    }

    /** Devuelve el correo si el enlace es auténtico; null si fue alterado. */
    public function verificar(string $c, string $t): ?string
    {
        $correo = self::desdeB64($c);
        if ($correo === null || filter_var($correo, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }
        return hash_equals($this->firma($correo), $t) ? $correo : null;
    }

    public function darDeBaja(string $correo, \DateTimeImmutable $fecha): void
    {
        $this->bd->pdo->prepare('INSERT OR IGNORE INTO bajas (correo, fecha) VALUES (?, ?)')
            ->execute([strtolower($correo), \McpCorreo\Almacen\Fecha::utc($fecha)]);
    }

    public function estaDadoDeBaja(string $correo): bool
    {
        $st = $this->bd->pdo->prepare('SELECT 1 FROM bajas WHERE correo = ?');
        $st->execute([strtolower($correo)]);
        return $st->fetchColumn() !== false;
    }

    private function firma(string $correo): string
    {
        return self::b64(hash_hmac('sha256', $correo, $this->secreto, true));
    }

    private static function b64(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }

    private static function desdeB64(string $s): ?string
    {
        if (!preg_match('/^[A-Za-z0-9_-]{1,400}$/', $s)) {
            return null;
        }
        $r = base64_decode(strtr($s, '-_', '+/'), true);
        return $r === false ? null : $r;
    }
}
