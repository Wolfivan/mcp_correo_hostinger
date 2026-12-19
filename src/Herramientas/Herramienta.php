<?php

declare(strict_types=1);

namespace McpCorreo\Herramientas;

interface Herramienta
{
    public function nombre(): string;

    public function descripcion(): string;

    /** @return array<string, mixed> JSON Schema de los argumentos */
    public function esquemaEntrada(): array;

    /**
     * @param array<string, mixed> $argumentos
     * @return string texto que recibe Claude
     * @throws ArgumentoInvalido cuando los argumentos no cumplen el esquema
     */
    public function ejecutar(array $argumentos): string;
}
