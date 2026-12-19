<?php

declare(strict_types=1);

namespace McpCorreo\Herramientas;

use McpCorreo\Buzon\BuzonInterface;
use McpCorreo\Buzon\Correo;

final class ListarCorreos implements Herramienta
{
    public function __construct(private readonly BuzonInterface $buzon)
    {
    }

    public function nombre(): string
    {
        return 'listar_correos';
    }

    public function descripcion(): string
    {
        return 'Lista los correos de una carpeta del buzón comercial, del más reciente al más antiguo. '
            . 'Devuelve uid, remitente, asunto, fecha y si está leído. Usa leer_correo con el uid para ver el contenido.';
    }

    public function esquemaEntrada(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'carpeta' => ['type' => 'string', 'description' => 'Carpeta IMAP. Por defecto INBOX.', 'default' => 'INBOX'],
                'limite' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 20],
                'solo_no_leidos' => ['type' => 'boolean', 'default' => false],
            ],
            'additionalProperties' => false,
        ];
    }

    public function ejecutar(array $argumentos): string
    {
        $carpeta = Validacion::carpeta($argumentos);
        $limite = Validacion::enteroEnRango($argumentos, 'limite', 1, 50, 20);
        $soloNoLeidos = Validacion::booleano($argumentos, 'solo_no_leidos', false);

        $correos = $this->buzon->listar($carpeta, $limite, $soloNoLeidos);

        return json_encode(
            ['carpeta' => $carpeta, 'total' => count($correos), 'correos' => array_map(static fn (Correo $c) => $c->resumen(), $correos)],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );
    }
}
