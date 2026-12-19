<?php

declare(strict_types=1);

namespace McpCorreo\Tests\Unit;

use McpCorreo\Buzon\BuzonSimulado;
use McpCorreo\Herramientas\ListarCorreos;
use McpCorreo\Mcp\Servidor;
use McpCorreo\Mcp\TransporteHttp;
use McpCorreo\Seguridad\FiltroIp;
use PHPUnit\Framework\TestCase;

final class TransporteHttpTest extends TestCase
{
    private const RUTA = 'a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6e7f8';
    private const IP_ANTHROPIC = '160.79.104.10';
    private const PING = '{"jsonrpc":"2.0","id":1,"method":"ping"}';

    private TransporteHttp $transporte;

    protected function setUp(): void
    {
        $servidor = new Servidor([new ListarCorreos(BuzonSimulado::conEjemplos())]);
        $this->transporte = new TransporteHttp($servidor, self::RUTA, new FiltroIp(['160.79.104.0/21']));
    }

    public function testPeticionValidaResponde200ConJson(): void
    {
        $r = $this->transporte->atender('POST', '/' . self::RUTA, self::IP_ANTHROPIC, null, self::PING);
        self::assertSame(200, $r->estado);
        self::assertStringStartsWith('application/json', $r->cabeceras['Content-Type']);
        self::assertSame(1, json_decode($r->cuerpo, true)['id']);
    }

    public function testRutaEquivocadaResponde404(): void
    {
        self::assertSame(404, $this->transporte->atender('POST', '/mcp', self::IP_ANTHROPIC, null, self::PING)->estado);
    }

    public function testIpFueraDelRangoResponde403(): void
    {
        self::assertSame(403, $this->transporte->atender('POST', '/' . self::RUTA, '8.8.8.8', null, self::PING)->estado);
    }

    public function testOrigenDesconocidoResponde403(): void
    {
        $r = $this->transporte->atender('POST', '/' . self::RUTA, self::IP_ANTHROPIC, 'https://malicioso.example', self::PING);
        self::assertSame(403, $r->estado);
    }

    public function testGetResponde405(): void
    {
        $r = $this->transporte->atender('GET', '/' . self::RUTA, self::IP_ANTHROPIC, null, '');
        self::assertSame(405, $r->estado);
        self::assertSame('POST', $r->cabeceras['Allow']);
    }

    public function testNotificacionResponde202(): void
    {
        $r = $this->transporte->atender('POST', '/' . self::RUTA, self::IP_ANTHROPIC, null, '{"jsonrpc":"2.0","method":"notifications/initialized"}');
        self::assertSame(202, $r->estado);
    }

    public function testCuerpoDemasiadoGrandeResponde413(): void
    {
        $r = $this->transporte->atender('POST', '/' . self::RUTA, self::IP_ANTHROPIC, null, str_repeat('a', 1_048_577));
        self::assertSame(413, $r->estado);
    }

    public function testRutaSecretaCortaSeRechaza(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new TransporteHttp(new Servidor([]), 'corta', new FiltroIp([]));
    }
}
