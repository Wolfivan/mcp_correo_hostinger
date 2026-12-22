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

    /**
     * @param array<string, mixed> $args
     * @return list<string>
     */
    public static function destinatarios(array $args, string $clave, int $maximo): array
    {
        $valor = $args[$clave] ?? null;
        if (is_string($valor)) {
            $valor = [$valor];
        }
        if (!is_array($valor) || $valor === [] || count($valor) > $maximo || !array_is_list($valor)) {
            throw new ArgumentoInvalido("{$clave} debe tener entre 1 y {$maximo} direcciones de correo.");
        }
        $limpias = [];
        foreach ($valor as $direccion) {
            if (
                !is_string($direccion) || preg_match('/[\r\n,;<>]/', $direccion)
                || filter_var($direccion, FILTER_VALIDATE_EMAIL) === false
            ) {
                throw new ArgumentoInvalido("{$clave} contiene una dirección de correo inválida.");
            }
            $limpias[] = strtolower($direccion);
        }
        return array_values(array_unique($limpias));
    }

    /** @param array<string, mixed> $args */
    public static function textoUnaLinea(array $args, string $clave, int $maximo): string
    {
        $valor = $args[$clave] ?? null;
        if (
            !is_string($valor) || trim($valor) === '' || mb_strlen($valor) > $maximo
            || preg_match('/[\x00-\x1F\x7F]/u', $valor)
        ) {
            throw new ArgumentoInvalido("{$clave} debe ser texto de una sola línea, de 1 a {$maximo} caracteres.");
        }
        return trim($valor);
    }

    /** @param array<string, mixed> $args */
    public static function textoLargo(array $args, string $clave, int $maximo): string
    {
        $valor = $args[$clave] ?? null;
        if (!is_string($valor) || trim($valor) === '' || mb_strlen($valor) > $maximo || !mb_check_encoding($valor, 'UTF-8')) {
            throw new ArgumentoInvalido("{$clave} debe ser texto de 1 a {$maximo} caracteres.");
        }
        return str_replace("\0", '', $valor);
    }
}
