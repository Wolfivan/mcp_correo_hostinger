<?php

declare(strict_types=1);

namespace McpCorreo\Tests\Unit;

use McpCorreo\Seguridad\FiltroIp;
use PHPUnit\Framework\TestCase;

final class FiltroIpTest extends TestCase
{
    public function testRangoDeAnthropic(): void
    {
        $filtro = FiltroIp::desdeTexto('160.79.104.0/21');
        self::assertTrue($filtro->permite('160.79.104.0'));
        self::assertTrue($filtro->permite('160.79.111.255'));
        self::assertFalse($filtro->permite('160.79.112.0'));
        self::assertFalse($filtro->permite('160.79.103.255'));
    }

    public function testVariosRangosYEntradasRaras(): void
    {
        $filtro = FiltroIp::desdeTexto('10.0.0.1, 192.168.0.0/16');
        self::assertTrue($filtro->permite('10.0.0.1'));
        self::assertFalse($filtro->permite('10.0.0.2'));
        self::assertTrue($filtro->permite('192.168.44.3'));
        self::assertFalse($filtro->permite('no-es-ip'));
        self::assertFalse($filtro->permite('::1'));
    }

    public function testRangoInvalidoLanzaError(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        FiltroIp::desdeTexto('300.1.1.1/8');
    }
}
