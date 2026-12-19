<?php

declare(strict_types=1);

namespace McpCorreo\Envios;

use McpCorreo\Buzon\Borrador;

/** Para pruebas y desarrollo: guarda lo que se habría enviado. */
final class EnviadorSimulado implements Enviador
{
    /** @var list<array{Borrador, array<string, string>}> */
    public array $enviados = [];
    public bool $fallar = false;

    public function enviar(Borrador $borrador, array $cabeceras): void
    {
        if ($this->fallar) {
            throw new \RuntimeException('Fallo simulado de SMTP.');
        }
        $this->enviados[] = [$borrador, $cabeceras];
    }
}
