<?php

declare(strict_types=1);

namespace McpCorreo\Tests\Unit;

use McpCorreo\Buzon\BuzonSimulado;
use McpCorreo\Herramientas\ArgumentoInvalido;
use McpCorreo\Herramientas\CrearBorrador;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CrearBorradorTest extends TestCase
{
    private BuzonSimulado $buzon;
    private CrearBorrador $herramienta;

    protected function setUp(): void
    {
        $this->buzon = new BuzonSimulado();
        $this->herramienta = new CrearBorrador($this->buzon);
    }

    public function testGuardaElBorradorSinEnviar(): void
    {
        $texto = $this->herramienta->ejecutar([
            'para' => ['Gestion.Humana@Example.com', 'gestion.humana@example.com'],
            'asunto' => 'Programa de bienestar para su equipo',
            'cuerpo' => "Hola,\n\nLe escribo de Vitta Minds.",
        ]);

        self::assertCount(1, $this->buzon->borradores);
        self::assertSame(['gestion.humana@example.com'], $this->buzon->borradores[0]->para);
        self::assertStringContainsString('No se ha enviado', $texto);
    }

    public function testAceptaUnaSolaDireccionComoTexto(): void
    {
        $this->herramienta->ejecutar(['para' => 'sst@example.com', 'asunto' => 'Hola', 'cuerpo' => 'Texto']);
        self::assertSame(['sst@example.com'], $this->buzon->borradores[0]->para);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function invalidos(): iterable
    {
        $ok = ['para' => ['a@example.com'], 'asunto' => 'Asunto', 'cuerpo' => 'Cuerpo'];
        yield 'sin destinatario' => [['para' => []] + $ok];
        yield 'dirección inválida' => [['para' => ['no-es-correo']] + $ok];
        yield 'inyección de cabecera en dirección' => [['para' => ["a@example.com\r\nBcc: todos@example.com"]] + $ok];
        yield 'dos direcciones en una' => [['para' => ['a@example.com, b@example.com']] + $ok];
        yield 'demasiados destinatarios' => [['para' => ['a@example.com', 'b@example.com', 'c@example.com', 'd@example.com', 'e@example.com', 'f@example.com']] + $ok];
        yield 'asunto con salto de línea' => [['asunto' => "Hola\r\nBcc: x@example.com"] + $ok];
        yield 'asunto vacío' => [['asunto' => '  '] + $ok];
        yield 'asunto demasiado largo' => [['asunto' => str_repeat('a', 201)] + $ok];
        yield 'cuerpo vacío' => [['cuerpo' => ''] + $ok];
        yield 'cuerpo con UTF-8 roto' => [['cuerpo' => "\xC3\x28"] + $ok];
    }

    #[DataProvider('invalidos')]
    public function testRechazaArgumentosInvalidos(array $args): void
    {
        $this->expectException(ArgumentoInvalido::class);
        try {
            $this->herramienta->ejecutar($args);
        } finally {
            self::assertSame([], $this->buzon->borradores);
        }
    }
}
