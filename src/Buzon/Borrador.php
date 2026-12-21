<?php

declare(strict_types=1);

namespace McpCorreo\Buzon;

final class Borrador
{
    /** @param list<string> $para */
    public function __construct(
        public readonly array $para,
        public readonly string $asunto,
        public readonly string $cuerpoTexto,
        public readonly ?string $cuerpoHtml = null,
        /** Nombre que ve el destinatario; null usa el de la configuración. */
        public readonly ?string $nombreRemitente = null,
    ) {
    }
}
