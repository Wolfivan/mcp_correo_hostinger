<?php

declare(strict_types=1);

namespace McpCorreo\Plantillas;

use McpCorreo\Herramientas\ArgumentoInvalido;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * Plantillas de correo en plantillas/<nombre>/ con plantilla.html.twig, plantilla.txt.twig y meta.json.
 * Las variables las pone Claude, así que se escapan en HTML y solo se aceptan las declaradas en meta.json.
 */
final class Plantillas
{
    private readonly Environment $twig;

    public function __construct(private readonly string $carpeta)
    {
        $this->twig = new Environment(new FilesystemLoader($carpeta), [
            'autoescape' => static fn (string $nombre): string|false => str_ends_with($nombre, '.html.twig') ? 'html' : false,
            'strict_variables' => true,
            'cache' => false,
        ]);
    }

    /** @return list<array{nombre: string, descripcion: string, variables: list<string>}> */
    public function listar(): array
    {
        $lista = [];
        foreach (glob($this->carpeta . '/*/meta.json') ?: [] as $archivo) {
            $nombre = basename(dirname($archivo));
            if (str_starts_with($nombre, '_')) {
                continue;
            }
            $meta = $this->meta($nombre);
            $lista[] = ['nombre' => $nombre, 'descripcion' => $meta['descripcion'], 'variables' => $meta['variables']];
        }
        usort($lista, static fn ($a, $b) => strcmp($a['nombre'], $b['nombre']));
        return $lista;
    }

    /**
     * @param array<string, mixed> $variables
     * @return array{html: string, texto: string}
     */
    public function renderizar(string $nombre, array $variables): array
    {
        if (!preg_match('/^[a-z0-9][a-z0-9-]{0,49}$/', $nombre) || !is_file("{$this->carpeta}/{$nombre}/meta.json")) {
            throw new ArgumentoInvalido('Esa plantilla no existe. Usa listar_plantillas.');
        }
        $meta = $this->meta($nombre);

        $sobrantes = array_diff(array_keys($variables), $meta['variables']);
        $faltantes = array_diff($meta['variables'], array_keys($variables));
        if ($sobrantes !== [] || $faltantes !== []) {
            throw new ArgumentoInvalido('La plantilla ' . $nombre . ' usa exactamente estas variables: ' . implode(', ', $meta['variables']) . '.');
        }
        foreach ($variables as $clave => $valor) {
            if (
                !is_string($valor) || mb_strlen($valor) > 5000 || !mb_check_encoding($valor, 'UTF-8')
                || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $valor)
            ) {
                throw new ArgumentoInvalido("La variable {$clave} debe ser texto de hasta 5000 caracteres.");
            }
        }

        return [
            'html' => $this->twig->render("{$nombre}/plantilla.html.twig", $variables),
            'texto' => $this->twig->render("{$nombre}/plantilla.txt.twig", $variables),
        ];
    }

    /** @return array{descripcion: string, variables: list<string>} */
    private function meta(string $nombre): array
    {
        $datos = json_decode((string) file_get_contents("{$this->carpeta}/{$nombre}/meta.json"), true);
        if (!is_array($datos) || !is_string($datos['descripcion'] ?? null) || !is_array($datos['variables'] ?? null)) {
            throw new \RuntimeException("meta.json inválido en la plantilla {$nombre}.");
        }
        return ['descripcion' => $datos['descripcion'], 'variables' => array_values(array_map('strval', $datos['variables']))];
    }
}
