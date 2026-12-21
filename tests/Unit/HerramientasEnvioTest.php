<?php

declare(strict_types=1);

namespace McpCorreo\Tests\Unit;

use McpCorreo\Almacen\BaseDatos;
use McpCorreo\Almacen\Registro;
use McpCorreo\Envios\Bajas;
use McpCorreo\Envios\ColaEnvios;
use McpCorreo\Envios\EnviadorSimulado;
use McpCorreo\Herramientas\ArgumentoInvalido;
use McpCorreo\Herramientas\EstadoEnvios;
use McpCorreo\Herramientas\ListarPlantillas;
use McpCorreo\Herramientas\SolicitarEnvio;
use McpCorreo\Plantillas\Plantillas;
use PHPUnit\Framework\TestCase;

final class HerramientasEnvioTest extends TestCase
{
    private ColaEnvios $cola;
    private Bajas $bajas;
    private EnviadorSimulado $enviador;
    private SolicitarEnvio $solicitar;
    private \Closure $reloj;

    protected function setUp(): void
    {
        $bd = BaseDatos::enMemoria();
        $this->enviador = new EnviadorSimulado();
        $this->bajas = new Bajas($bd, str_repeat('s', 40), 'https://x/baja');
        $this->cola = new ColaEnvios($bd, new Registro($bd), $this->bajas, $this->enviador, 20, 15, 'Pie');
        $this->reloj = static fn (): \DateTimeImmutable => new \DateTimeImmutable('2026-12-19T10:00:00Z');
        $this->solicitar = new SolicitarEnvio($this->cola, new Plantillas(dirname(__DIR__, 2) . '/plantillas'), $this->reloj);
    }

    public function testSolicitudConCuerpoQuedaPendienteSinEnviar(): void
    {
        $texto = $this->solicitar->ejecutar(['para' => 'ana@example.com', 'asunto' => 'Hola', 'cuerpo' => 'Texto']);
        self::assertStringContainsString('pendiente', $texto);
        self::assertSame('pendiente', $this->cola->listar(null, 1)[0]['estado']);
        self::assertSame([], $this->enviador->enviados);
    }

    public function testSolicitudConPlantilla(): void
    {
        $this->solicitar->ejecutar(['para' => 'ana@example.com', 'asunto' => 'Hola', 'plantilla' => 'base',
            'variables' => ['nombre' => 'Ana', 'mensaje' => 'Hola', 'firma' => 'Iván']]);
        $fila = $this->cola->listar(null, 1)[0];
        self::assertSame('base', $fila['plantilla']);
        self::assertStringContainsString('Ana', (string) $fila['html']);
    }

    public function testElNombreDelRemitenteViajaHastaElEnvio(): void
    {
        $this->solicitar->ejecutar(['para' => 'ana@example.com', 'asunto' => 'Hola', 'cuerpo' => 'Texto',
            'remitente' => 'Equipo comercial · Vitta Minds']);
        $fila = $this->cola->listar(null, 1)[0];
        self::assertSame('Equipo comercial · Vitta Minds', $fila['remitente']);

        $this->cola->aprobar((int) $fila['id'], 'ivan', ($this->reloj)());
        $this->cola->procesar(($this->reloj)());
        self::assertSame('Equipo comercial · Vitta Minds', $this->enviador->enviados[0][0]->nombreRemitente);
    }

    public function testSinRemitenteSeUsaElDeLaConfiguracion(): void
    {
        $this->solicitar->ejecutar(['para' => 'ana@example.com', 'asunto' => 'Hola', 'cuerpo' => 'Texto']);
        $fila = $this->cola->listar(null, 1)[0];
        self::assertNull($fila['remitente']);
        $this->cola->aprobar((int) $fila['id'], 'ivan', ($this->reloj)());
        $this->cola->procesar(($this->reloj)());
        self::assertNull($this->enviador->enviados[0][0]->nombreRemitente);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function argumentosMalos(): iterable
    {
        yield 'sin cuerpo ni plantilla' => [['para' => 'a@example.com', 'asunto' => 'x']];
        yield 'cuerpo y plantilla' => [['para' => 'a@example.com', 'asunto' => 'x', 'cuerpo' => 'y', 'plantilla' => 'base']];
        yield 'dos destinatarios' => [['para' => 'a@example.com, b@example.com', 'asunto' => 'x', 'cuerpo' => 'y']];
        yield 'correo inválido' => [['para' => 'no-es-correo', 'asunto' => 'x', 'cuerpo' => 'y']];
        yield 'remitente con salto de línea' => [['para' => 'a@example.com', 'asunto' => 'x', 'cuerpo' => 'y', 'remitente' => "Ana\r\nBcc: x@example.com"]];
        yield 'remitente muy largo' => [['para' => 'a@example.com', 'asunto' => 'x', 'cuerpo' => 'y', 'remitente' => str_repeat('a', 81)]];
        yield 'asunto con salto' => [['para' => 'a@example.com', 'asunto' => "x\r\nBcc: z@example.com", 'cuerpo' => 'y']];
        yield 'variables como lista' => [['para' => 'a@example.com', 'asunto' => 'x', 'plantilla' => 'base', 'variables' => ['a', 'b']]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('argumentosMalos')]
    public function testArgumentosMalos(array $argumentos): void
    {
        $this->expectException(ArgumentoInvalido::class);
        $this->solicitar->ejecutar($argumentos);
    }

    public function testDestinatarioDadoDeBajaSeExplica(): void
    {
        $this->bajas->darDeBaja('ana@example.com', ($this->reloj)());
        $this->expectException(ArgumentoInvalido::class);
        $this->expectExceptionMessage('no recibir');
        $this->solicitar->ejecutar(['para' => 'ana@example.com', 'asunto' => 'Hola', 'cuerpo' => 'Texto']);
    }

    public function testEstadoEnviosDevuelveCupoYLista(): void
    {
        $this->solicitar->ejecutar(['para' => 'ana@example.com', 'asunto' => 'Hola', 'cuerpo' => 'Texto']);
        $datos = json_decode((new EstadoEnvios($this->cola, $this->reloj))->ejecutar(['estado' => 'pendiente']), true);
        self::assertSame(['hora' => 20, 'dia' => 15], $datos['cupo_restante']);
        self::assertSame('ana@example.com', $datos['envios'][0]['para']);
        self::assertArrayNotHasKey('texto', $datos['envios'][0]);
    }

    public function testEstadoInvalido(): void
    {
        $this->expectException(ArgumentoInvalido::class);
        (new EstadoEnvios($this->cola, $this->reloj))->ejecutar(['estado' => 'cualquiera']);
    }

    public function testListarPlantillas(): void
    {
        $datos = (new ListarPlantillas(new Plantillas(dirname(__DIR__, 2) . '/plantillas')))->ejecutar([]);
        self::assertStringContainsString('base', $datos);
        self::assertStringContainsString('nombre', $datos);
    }
}
