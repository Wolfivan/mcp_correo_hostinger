<?php

declare(strict_types=1);

namespace McpCorreo\Mcp;

final class RespuestaHttp
{
    /** @param array<string, string> $cabeceras */
    public function __construct(
        public readonly int $estado,
        public readonly string $cuerpo = '',
        public readonly array $cabeceras = [],
    ) {
    }
}
