<?php

declare(strict_types=1);

namespace McpCorreo\Envios;

use McpCorreo\Buzon\Borrador;

interface Enviador
{
    /**
     * @param array<string, string> $cabeceras
     * @throws \RuntimeException si el servidor SMTP rechaza el envío
     */
    public function enviar(Borrador $borrador, array $cabeceras): void;
}
