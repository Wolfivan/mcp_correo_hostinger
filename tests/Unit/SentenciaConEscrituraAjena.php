<?php

declare(strict_types=1);

namespace McpCorreo\Tests\Unit;

/** Antes de cada INSERT, UPDATE o DELETE, otra conexión escribe en la base: así se ve en producción una petición simultánea. */
final class SentenciaConEscrituraAjena extends \PDOStatement
{
    protected function __construct(private readonly \PDO $otra)
    {
    }

    public function execute(?array $params = null): bool
    {
        if (!str_starts_with($this->queryString, 'SELECT')) {
            $this->otra->exec("INSERT INTO registro (fecha, accion, actor) VALUES ('2026-12-19', 'ajena', 'otra')");
        }
        return parent::execute($params);
    }
}
