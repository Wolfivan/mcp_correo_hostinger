<?php

declare(strict_types=1);

namespace McpCorreo\Tests\Unit;

use McpCorreo\Almacen\BaseDatos;
use McpCorreo\Almacen\Registro;
use McpCorreo\Buzon\Borrador;
use McpCorreo\Envios\Bajas;
use McpCorreo\Envios\ColaEnvios;
use McpCorreo\Envios\EnviadorSimulado;
use McpCorreo\Envios\EnvioRechazado;
use PHPUnit\Framework\TestCase;

final class ColaEnviosTest extends TestCase
{

    private BaseDatos $bd;
    private Bajas $bajas;
    private EnviadorSimulado $enviador;
    private \DateTimeImmutable $ahora;

    protected function setUp(): void
    {
        $this->bd = BaseDatos::enMemoria();
        $this->bajas = new Bajas($this->bd, str_repeat('s', 40), 'https://correo.example.com/baja');
        $this->enviador = new EnviadorSimulado();
        $this->ahora = new \DateTimeImmutable('2026-12-19T10:00:00Z');
    }

    private function cola(int $hora = 20, int $dia = 15): ColaEnvios
    {
        return new ColaEnvios($this->bd, new Registro($this->bd), $this->bajas, $this->enviador, $hora, $dia, 'Empresa de prueba');
    }

    private function borrador(string $para = 'cliente@example.com', ?string $html = null): Borrador
    {
        return new Borrador([$para], 'Hola', 'Cuerpo del correo', $html);
    }

    public function testSolicitudQuedaPendienteYNoSale(): void
    {
        $cola = $this->cola();
        $id = $cola->solicitar($this->borrador(), null, 'claude', $this->ahora);
        self::assertSame('pendiente', $cola->obtener($id)['estado']);
        $cola->procesar($this->ahora);
        self::assertSame([], $this->enviador->enviados);
    }

    public function testAprobadoSaleConPieYEnlaceDeBaja(): void
    {
        $cola = $this->cola();
        $id = $cola->solicitar($this->borrador(html: '<html><body><p>Hola</p></body></html>'), null, 'claude', $this->ahora);
        $cola->aprobar($id, 'ivan', $this->ahora);
        $r = $cola->procesar($this->ahora);

        self::assertSame(1, $r['enviados']);
        self::assertSame('enviado', $cola->obtener($id)['estado']);
        [$enviado, $cabeceras] = $this->enviador->enviados[0];
        self::assertStringContainsString('Empresa de prueba', $enviado->cuerpoTexto);
        self::assertStringContainsString('https://correo.example.com/baja?c=', $enviado->cuerpoTexto);
        self::assertMatchesRegularExpression('~Darme de baja</a></p></body>~', (string) $enviado->cuerpoHtml);
        self::assertSame('List-Unsubscribe=One-Click', $cabeceras['List-Unsubscribe-Post']);
        self::assertStringStartsWith('<https://correo.example.com/baja?c=', $cabeceras['List-Unsubscribe']);
    }

    public function testUnSoloDestinatario(): void
    {
        $this->expectException(EnvioRechazado::class);
        $this->cola()->solicitar(new Borrador(['a@example.com', 'b@example.com'], 'x', 'y'), null, 'claude', $this->ahora);
    }

    public function testNoSePuedeSolicitarAQuienSeDioDeBaja(): void
    {
        $this->bajas->darDeBaja('Cliente@Example.com', $this->ahora);
        $this->expectException(EnvioRechazado::class);
        $this->cola()->solicitar($this->borrador('cliente@example.com'), null, 'claude', $this->ahora);
    }

    public function testBajaDespuesDeAprobarBloqueaElEnvio(): void
    {
        $cola = $this->cola();
        $id = $cola->solicitar($this->borrador(), null, 'claude', $this->ahora);
        $cola->aprobar($id, 'ivan', $this->ahora);
        $this->bajas->darDeBaja('cliente@example.com', $this->ahora);

        $r = $cola->procesar($this->ahora);
        self::assertSame(1, $r['bloqueados']);
        self::assertSame('bloqueado', $cola->obtener($id)['estado']);
        self::assertSame([], $this->enviador->enviados);
    }

    public function testLimiteDiarioDejaElRestoEnEsperaHastaQueCorraLaVentana(): void
    {
        $cola = $this->cola(hora: 20, dia: 2);
        $ids = [];
        for ($i = 0; $i < 3; $i++) {
            $ids[] = $id = $cola->solicitar($this->borrador("c{$i}@example.com"), null, 'claude', $this->ahora);
            $cola->aprobar($id, 'ivan', $this->ahora);
        }

        $r = $cola->procesar($this->ahora);
        self::assertSame(2, $r['enviados']);
        self::assertSame(1, $r['en_espera']);
        self::assertSame(['hora' => 18, 'dia' => 0], $cola->cupo($this->ahora));

        $r = $cola->procesar($this->ahora->modify('+23 hours'));
        self::assertSame(0, $r['enviados'], 'Aún no pasan 24 horas');

        $r = $cola->procesar($this->ahora->modify('+24 hours +1 second'));
        self::assertSame(1, $r['enviados']);
        self::assertSame('enviado', $cola->obtener($ids[2])['estado']);
    }

    public function testLimitePorHora(): void
    {
        $cola = $this->cola(hora: 1, dia: 10);
        foreach (['a', 'b'] as $n) {
            $cola->aprobar($cola->solicitar($this->borrador("{$n}@example.com"), null, 'claude', $this->ahora), 'ivan', $this->ahora);
        }
        self::assertSame(1, $cola->procesar($this->ahora)['enviados']);
        self::assertSame(0, $cola->procesar($this->ahora->modify('+30 minutes'))['enviados']);
        self::assertSame(1, $cola->procesar($this->ahora->modify('+61 minutes'))['enviados']);
    }

    public function testTresFallosLoMarcanFallido(): void
    {
        $cola = $this->cola();
        $id = $cola->solicitar($this->borrador(), null, 'claude', $this->ahora);
        $cola->aprobar($id, 'ivan', $this->ahora);
        $this->enviador->fallar = true;

        $cola->procesar($this->ahora);
        $cola->procesar($this->ahora);
        self::assertSame('aprobado', $cola->obtener($id)['estado']);
        $cola->procesar($this->ahora);
        self::assertSame('fallido', $cola->obtener($id)['estado']);
        self::assertSame(3, (int) $cola->obtener($id)['intentos']);
    }

    public function testSoloSeApruebaLoPendiente(): void
    {
        $cola = $this->cola();
        $id = $cola->solicitar($this->borrador(), null, 'claude', $this->ahora);
        $cola->rechazar($id, 'ivan', $this->ahora);
        $this->expectException(EnvioRechazado::class);
        $cola->aprobar($id, 'ivan', $this->ahora);
    }

    public function testRegistroGuardaCadaPaso(): void
    {
        $cola = $this->cola();
        $id = $cola->solicitar($this->borrador(), null, 'claude', $this->ahora);
        $cola->aprobar($id, 'ivan', $this->ahora);
        $cola->procesar($this->ahora);
        $acciones = array_column((new Registro($this->bd))->ultimos(10), 'accion');
        self::assertEqualsCanonicalizing(['solicitud', 'aprobado', 'enviado'], $acciones);
    }
}
