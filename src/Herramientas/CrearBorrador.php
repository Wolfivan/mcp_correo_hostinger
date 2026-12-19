<?php

declare(strict_types=1);

namespace McpCorreo\Herramientas;

use McpCorreo\Buzon\Borrador;
use McpCorreo\Buzon\BuzonInterface;

/** Guarda un correo en Borradores para que una persona lo revise. Esta herramienta no envía nada. */
final class CrearBorrador implements Herramienta
{
    public function __construct(private readonly BuzonInterface $buzon)
    {
    }

    public function nombre(): string
    {
        return 'crear_borrador';
    }

    public function descripcion(): string
    {
        return 'Guarda un correo en la carpeta de Borradores del buzón comercial para que una persona lo revise. '
            . 'No envía el correo.';
    }

    public function esquemaEntrada(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'para' => ['type' => 'array', 'items' => ['type' => 'string', 'format' => 'email'], 'minItems' => 1, 'maxItems' => 5],
                'asunto' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 200],
                'cuerpo' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 20000, 'description' => 'Texto plano del correo'],
            ],
            'required' => ['para', 'asunto', 'cuerpo'],
            'additionalProperties' => false,
        ];
    }

    public function ejecutar(array $argumentos): string
    {
        $borrador = new Borrador(
            Validacion::destinatarios($argumentos, 'para', 5),
            Validacion::textoUnaLinea($argumentos, 'asunto', 200),
            Validacion::textoLargo($argumentos, 'cuerpo', 20000),
        );

        $carpeta = $this->buzon->guardarBorrador($borrador);

        return "Borrador guardado en {$carpeta} para " . implode(', ', $borrador->para)
            . '. No se ha enviado: una persona debe revisarlo.';
    }
}
