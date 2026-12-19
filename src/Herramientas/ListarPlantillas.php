<?php

declare(strict_types=1);

namespace McpCorreo\Herramientas;

use McpCorreo\Plantillas\Plantillas;

final class ListarPlantillas implements Herramienta
{
    public function __construct(private readonly Plantillas $plantillas)
    {
    }

    public function nombre(): string
    {
        return 'listar_plantillas';
    }

    public function descripcion(): string
    {
        return 'Lista las plantillas de correo disponibles con su descripción y las variables que necesita cada una.';
    }

    public function esquemaEntrada(): array
    {
        return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];
    }

    public function ejecutar(array $argumentos): string
    {
        return json_encode(['plantillas' => $this->plantillas->listar()], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
