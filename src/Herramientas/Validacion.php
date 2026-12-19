<?php

declare(strict_types=1);

namespace McpCorreo\Herramientas;

/** Validaciones comunes de argumentos. Todo lo que llega de afuera se valida aquí. */
final class Validacion
{
    /** @param array<string, mixed> $args */
    public static function carpeta(array $args): string
    {
        $carpeta = $args['carpeta'] ?? 'INBOX';
        if (!is_string($carpeta) || !preg_match('/^[\p{L}\p{N} ._\/-]{1,64}$/u', $carpeta)) {
            throw new ArgumentoInvalido('carpeta debe ser un nombre de carpeta válido (máximo 64 caracteres).');
        }
        return $carpeta;
    }

    /** @param array<string, mixed> $args */
    public static function enteroEnRango(array $args, string $clave, int $min, int $max, ?int $porDefecto): int
    {
        $valor = $args[$clave] ?? $porDefecto;
        if (!is_int($valor) || $valor < $min || $valor > $max) {
            throw new ArgumentoInvalido("{$clave} debe ser un entero entre {$min} y {$max}.");
        }
        return $valor;
    }

    /** @param array<string, mixed> $args */
    public static function booleano(array $args, string $clave, bool $porDefecto): bool
    {
        $valor = $args[$clave] ?? $porDefecto;
        if (!is_bool($valor)) {
            throw new ArgumentoInvalido("{$clave} debe ser verdadero o falso.");
        }
        return $valor;
    }
}
