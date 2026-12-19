<?php

declare(strict_types=1);

namespace McpCorreo\Almacen;

/** Todas las fechas se guardan en UTC para que las comparaciones de texto sean correctas. */
final class Fecha
{
    public static function utc(\DateTimeInterface $fecha): string
    {
        return \DateTimeImmutable::createFromInterface($fecha)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }
}
