<?php

declare(strict_types=1);

namespace McpCorreo\Almacen;

/** Base SQLite del conector: cola de envíos, bajas y registro. Vive fuera de public_html. */
final class BaseDatos
{
    private const VERSION_ESQUEMA = 3;

    private function __construct(public readonly \PDO $pdo)
    {
    }

    public static function abrir(string $ruta): self
    {
        $pdo = new \PDO('sqlite:' . $ruta, null, null, [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('PRAGMA journal_mode = WAL; PRAGMA foreign_keys = ON; PRAGMA busy_timeout = 5000;');
        $bd = new self($pdo);
        $bd->migrar();
        if ($ruta !== ':memory:') {
            @chmod($ruta, 0600);
        }
        return $bd;
    }

    public static function enMemoria(): self
    {
        return self::abrir(':memory:');
    }

    private function migrar(): void
    {
        $version = (int) $this->pdo->query('PRAGMA user_version')->fetchColumn();
        if ($version >= self::VERSION_ESQUEMA) {
            return;
        }
        $this->pdo->beginTransaction();
        if ($version < 1) {
            $this->esquema1();
        }
        if ($version < 2) {
            $this->esquema2();
        }
        if ($version < 3) { // @phpstan-ignore smaller.alwaysTrue (deja de serlo con la versión 4)
            $this->pdo->exec('ALTER TABLE envios ADD COLUMN remitente TEXT');
        }
        $this->pdo->exec('PRAGMA user_version = ' . self::VERSION_ESQUEMA);
        $this->pdo->commit();
    }

    private function esquema1(): void
    {
        $this->pdo->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS envios (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                creado TEXT NOT NULL,
                actualizado TEXT NOT NULL,
                estado TEXT NOT NULL CHECK (estado IN ('pendiente','aprobado','enviado','rechazado','fallido','bloqueado')),
                para TEXT NOT NULL,
                asunto TEXT NOT NULL,
                texto TEXT NOT NULL,
                html TEXT,
                plantilla TEXT,
                aprobado_por TEXT,
                enviado TEXT,
                intentos INTEGER NOT NULL DEFAULT 0
            );
            CREATE INDEX IF NOT EXISTS envios_estado ON envios (estado);
            CREATE INDEX IF NOT EXISTS envios_enviado ON envios (enviado);
            CREATE TABLE IF NOT EXISTS bajas (
                correo TEXT PRIMARY KEY,
                fecha TEXT NOT NULL
            );
            CREATE TABLE IF NOT EXISTS registro (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                fecha TEXT NOT NULL,
                accion TEXT NOT NULL,
                actor TEXT NOT NULL,
                envio_id INTEGER,
                detalle TEXT NOT NULL DEFAULT ''
            );
            CREATE TABLE IF NOT EXISTS intentos_acceso (
                ip TEXT NOT NULL,
                fecha TEXT NOT NULL
            );
            SQL);
    }

    /** OAuth: clientes registrados, códigos de autorización y tokens. Solo se guarda el hash de códigos y tokens. */
    private function esquema2(): void
    {
        $this->pdo->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS oauth_clientes (
                client_id TEXT PRIMARY KEY,
                nombre TEXT NOT NULL,
                redirecciones TEXT NOT NULL,
                creado TEXT NOT NULL,
                ip TEXT NOT NULL
            );
            CREATE INDEX IF NOT EXISTS oauth_clientes_ip ON oauth_clientes (ip, creado);
            CREATE TABLE IF NOT EXISTS oauth_codigos (
                hash TEXT PRIMARY KEY,
                client_id TEXT NOT NULL,
                redireccion TEXT NOT NULL,
                desafio TEXT NOT NULL,
                recurso TEXT NOT NULL,
                familia TEXT NOT NULL,
                vence TEXT NOT NULL,
                usado INTEGER NOT NULL DEFAULT 0
            );
            CREATE TABLE IF NOT EXISTS oauth_tokens (
                hash TEXT PRIMARY KEY,
                tipo TEXT NOT NULL CHECK (tipo IN ('acceso','renovacion')),
                client_id TEXT NOT NULL,
                recurso TEXT NOT NULL,
                familia TEXT NOT NULL,
                vence TEXT NOT NULL
            );
            CREATE INDEX IF NOT EXISTS oauth_tokens_familia ON oauth_tokens (familia);
            SQL);
    }
}
