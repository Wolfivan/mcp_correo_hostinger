<?php

declare(strict_types=1);

namespace McpCorreo\Herramientas;

use McpCorreo\Envios\ColaEnvios;

final class EstadoEnvios implements Herramienta
{
    private const ESTADOS = ['pendiente', 'aprobado', 'enviado', 'rechazado', 'fallido', 'bloqueado'];

    public function __construct(private readonly ColaEnvios $cola, private readonly \Closure $reloj)
    {
    }

    public function nombre(): string
    {
        return 'estado_envios';
    }

    public function descripcion(): string
    {
        return 'Muestra las solicitudes de envío más recientes con su estado (pendiente, aprobado, enviado, '
            . 'rechazado, fallido, bloqueado) y cuántos envíos caben todavía en la hora y en el día.';
    }

    public function esquemaEntrada(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'estado' => ['type' => 'string', 'enum' => self::ESTADOS],
                'limite' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20],
            ],
            'additionalProperties' => false,
        ];
    }

    public function ejecutar(array $argumentos): string
    {
        $estado = $argumentos['estado'] ?? null;
        if ($estado !== null && !in_array($estado, self::ESTADOS, true)) {
            throw new ArgumentoInvalido('estado debe ser uno de: ' . implode(', ', self::ESTADOS) . '.');
        }
        $limite = Validacion::enteroEnRango($argumentos, 'limite', 1, 100, 20);

        $filas = $this->cola->listar($estado, $limite);
        $envios = array_map(static fn (array $f): array => [
            'id' => (int) $f['id'],
            'para' => $f['para'],
            'asunto' => $f['asunto'],
            'estado' => $f['estado'],
            'plantilla' => $f['plantilla'],
            'creado' => $f['creado'],
            'enviado' => $f['enviado'],
        ], $filas);

        return json_encode(
            ['cupo_restante' => $this->cola->cupo(($this->reloj)()), 'envios' => $envios],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );
    }
}
