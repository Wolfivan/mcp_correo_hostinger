<?php

declare(strict_types=1);

namespace McpCorreo\Tests\Unit;

use McpCorreo\Buzon\ArmadorMime;
use McpCorreo\Buzon\Borrador;
use McpCorreo\Plantillas\ImagenesIncrustadas;
use PHPUnit\Framework\TestCase;

final class ImagenesIncrustadasTest extends TestCase
{
    private string $carpeta;

    protected function setUp(): void
    {
        $this->carpeta = sys_get_temp_dir() . '/imagenes-' . bin2hex(random_bytes(4));
        mkdir($this->carpeta);
        // PNG de 1x1 píxel.
        file_put_contents($this->carpeta . '/logo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='));
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->carpeta . '/*') ?: []);
        rmdir($this->carpeta);
    }

    public function testSoloEncuentraImagenesQueExistenYConNombreValido(): void
    {
        $imagenes = new ImagenesIncrustadas($this->carpeta);
        $html = '<img src="cid:logo"><img src="cid:no-existe"><img src="cid:../secreto">';
        self::assertSame(['logo' => $this->carpeta . '/logo.png'], $imagenes->encontradas($html));
    }

    public function testVistaPreviaCambiaCidPorDatos(): void
    {
        $html = (new ImagenesIncrustadas($this->carpeta))->comoDatos('<img src="cid:logo" alt="x"><img src="cid:no-existe">');
        self::assertStringContainsString('src="data:image/png;base64,iVBOR', $html);
        self::assertStringContainsString('src="cid:no-existe"', $html);
    }

    public function testElCorreoLlevaLaImagenIncrustada(): void
    {
        $mime = (new ArmadorMime('comercial@example.com', 'Vitta Minds', new ImagenesIncrustadas($this->carpeta)))->armar(
            new Borrador(['sst@example.com'], 'Hola', 'Texto', '<p><img src="cid:logo" alt="Vitta Minds"></p>')
        );
        self::assertStringContainsString('multipart/related', $mime);
        self::assertMatchesRegularExpression('/^Content-ID: <logo>\r?$/m', $mime);
        self::assertStringContainsString('Content-Disposition: inline', $mime);
    }

    public function testSinImagenesElCorreoNoCambia(): void
    {
        $mime = (new ArmadorMime('comercial@example.com', '', new ImagenesIncrustadas($this->carpeta)))->armar(
            new Borrador(['sst@example.com'], 'Hola', 'Texto', '<p>Sin imágenes</p>')
        );
        self::assertStringNotContainsString('multipart/related', $mime);
    }
}
