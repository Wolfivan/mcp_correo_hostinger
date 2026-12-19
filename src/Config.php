<?php

declare(strict_types=1);

namespace McpCorreo;

/**
 * Configuración leída de variables de entorno o de un archivo .env.
 * Ningún valor sensible vive en el código: todo pasa por aquí.
 */
final class Config
{
    /** @param array<string, string> $valores */
    private function __construct(private readonly array $valores)
    {
    }

    public static function desdeArchivo(string $ruta): self
    {
        if (!is_file($ruta) || !is_readable($ruta)) {
            throw new \RuntimeException('No se encontró el archivo de configuración.');
        }

        $valores = [];
        foreach (file($ruta, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $linea) {
            $linea = trim($linea);
            if ($linea === '' || str_starts_with($linea, '#') || !str_contains($linea, '=')) {
                continue;
            }
            [$clave, $valor] = array_map('trim', explode('=', $linea, 2));
            if (!preg_match('/^[A-Z][A-Z0-9_]*$/', $clave)) {
                continue;
            }
            $valores[$clave] = self::limpiarValor($valor);
        }

        return new self($valores);
    }

    /** @param array<string, string> $valores */
    public static function desdeArreglo(array $valores): self
    {
        return new self($valores);
    }

    public function texto(string $clave, ?string $porDefecto = null): string
    {
        $valor = $this->valores[$clave] ?? getenv($clave);
        if ($valor === false || $valor === '') {
            if ($porDefecto === null) {
                throw new \RuntimeException("Falta la variable de configuración {$clave}.");
            }
            return $porDefecto;
        }
        return (string) $valor;
    }

    public function entero(string $clave, int $porDefecto): int
    {
        $valor = $this->texto($clave, (string) $porDefecto);
        if (!preg_match('/^\d+$/', $valor)) {
            throw new \RuntimeException("La variable {$clave} debe ser un número entero.");
        }
        return (int) $valor;
    }

    private static function limpiarValor(string $valor): string
    {
        if (preg_match('/^"(.*)"$/s', $valor, $m) || preg_match("/^'(.*)'$/s", $valor, $m)) {
            return $m[1];
        }
        // Quitar comentario al final solo si va precedido de espacio.
        return trim((string) preg_replace('/\s+#.*$/', '', $valor));
    }
}
