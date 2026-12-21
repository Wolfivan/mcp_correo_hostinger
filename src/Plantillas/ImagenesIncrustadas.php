<?php

declare(strict_types=1);

namespace McpCorreo\Plantillas;

use McpCorreo\Aplicacion;
use McpCorreo\Config;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * Imágenes de marca (PNG) que las plantillas usan con src="cid:<nombre>".
 * Viajan dentro del correo (Gmail y Outlook no muestran SVG; un PNG incrustado sí se ve sin depender de un servidor),
 * y en la vista del panel se cambian por datos en línea. Solo se leen archivos de su carpeta.
 */
final class ImagenesIncrustadas
{
    private const PATRON = '/src="cid:([a-z0-9][a-z0-9-]{0,39})"/';

    public function __construct(private readonly string $carpeta)
    {
    }

    public static function desdeConfig(Config $config): self
    {
        return new self(Aplicacion::rutaPlantillas($config) . '/_imagenes');
    }

    /** @return array<string, string> nombre => ruta del PNG */
    public function encontradas(string $html): array
    {
        preg_match_all(self::PATRON, $html, $m);
        $imagenes = [];
        foreach (array_unique($m[1]) as $nombre) {
            $ruta = "{$this->carpeta}/{$nombre}.png";
            if (is_file($ruta)) {
                $imagenes[$nombre] = $ruta;
            }
        }
        return $imagenes;
    }

    public function incrustar(PHPMailer $correo, string $html): void
    {
        foreach ($this->encontradas($html) as $nombre => $ruta) {
            $correo->addEmbeddedImage($ruta, $nombre, "{$nombre}.png", PHPMailer::ENCODING_BASE64, 'image/png');
        }
    }

    public function comoDatos(string $html): string
    {
        $imagenes = $this->encontradas($html);
        return (string) preg_replace_callback(
            self::PATRON,
            static fn (array $m): string => isset($imagenes[$m[1]])
                ? 'src="data:image/png;base64,' . base64_encode((string) file_get_contents($imagenes[$m[1]])) . '"'
                : $m[0],
            $html,
        );
    }
}
