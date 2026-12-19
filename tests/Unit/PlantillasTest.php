<?php

declare(strict_types=1);

namespace McpCorreo\Tests\Unit;

use McpCorreo\Herramientas\ArgumentoInvalido;
use McpCorreo\Plantillas\Plantillas;
use PHPUnit\Framework\TestCase;

final class PlantillasTest extends TestCase
{
    private Plantillas $plantillas;

    protected function setUp(): void
    {
        $this->plantillas = new Plantillas(dirname(__DIR__, 2) . '/plantillas');
    }

    private const VARS = ['nombre' => 'Ana', 'mensaje' => "Línea 1\nLínea 2", 'firma' => 'Iván'];

    public function testListaLaPlantillaBase(): void
    {
        $nombres = array_column($this->plantillas->listar(), 'nombre');
        self::assertContains('base', $nombres);
    }

    public function testRenderizaHtmlYTexto(): void
    {
        $r = $this->plantillas->renderizar('base', self::VARS);
        self::assertStringContainsString('Ana', $r['html']);
        self::assertStringContainsString('Línea 1<br />', $r['html']);
        self::assertStringContainsString("Línea 1\nLínea 2", $r['texto']);
    }

    public function testEscapaHtmlDeLasVariables(): void
    {
        $r = $this->plantillas->renderizar('base', ['nombre' => '<script>alert(1)</script>', 'mensaje' => '<a href="x">y</a>'] + self::VARS);
        self::assertStringNotContainsString('<script>', $r['html']);
        self::assertStringContainsString('&lt;script&gt;', $r['html']);
        self::assertStringNotContainsString('<a href="x">', $r['html']);
    }

    public function testVariablesDebenCoincidirExacto(): void
    {
        $this->expectException(ArgumentoInvalido::class);
        $this->plantillas->renderizar('base', ['extra' => 'x'] + self::VARS);
    }

    public function testFaltaUnaVariable(): void
    {
        $this->expectException(ArgumentoInvalido::class);
        $vars = self::VARS;
        unset($vars['firma']);
        $this->plantillas->renderizar('base', $vars);
    }

    public function testNombreConRutaNoSeAcepta(): void
    {
        $this->expectException(ArgumentoInvalido::class);
        $this->plantillas->renderizar('../base', self::VARS);
    }

    public function testCaracteresDeControlNoSeAceptan(): void
    {
        $this->expectException(ArgumentoInvalido::class);
        $this->plantillas->renderizar('base', ['nombre' => "Ana\x00"] + self::VARS);
    }
}
