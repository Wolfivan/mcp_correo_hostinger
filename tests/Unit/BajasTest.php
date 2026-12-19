<?php

declare(strict_types=1);

namespace McpCorreo\Tests\Unit;

use McpCorreo\Almacen\BaseDatos;
use McpCorreo\Almacen\Registro;
use McpCorreo\Envios\Bajas;
use McpCorreo\Web\PaginaBaja;
use PHPUnit\Framework\TestCase;

final class BajasTest extends TestCase
{
    private BaseDatos $bd;
    private Bajas $bajas;

    protected function setUp(): void
    {
        $this->bd = BaseDatos::enMemoria();
        $this->bajas = new Bajas($this->bd, str_repeat('s', 40), 'https://correo.example.com/baja');
    }

    /** @return array<string, string> */
    private function consulta(string $correo): array
    {
        parse_str((string) parse_url($this->bajas->enlace($correo), PHP_URL_QUERY), $q);
        return $q;
    }

    public function testSecretoCorto(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Bajas($this->bd, 'corto', 'https://x/baja');
    }

    public function testEnlaceAutenticoSeVerifica(): void
    {
        $q = $this->consulta('Ana@Example.com');
        self::assertSame('ana@example.com', $this->bajas->verificar($q['c'], $q['t']));
    }

    public function testEnlaceAlteradoNoSirve(): void
    {
        $q = $this->consulta('ana@example.com');
        $otro = $this->consulta('pedro@example.com');
        self::assertNull($this->bajas->verificar($otro['c'], $q['t']));
        self::assertNull($this->bajas->verificar($q['c'], $q['t'] . 'x'));
        self::assertNull($this->bajas->verificar('no base64!', $q['t']));
    }

    public function testOtroSecretoNoValidaElEnlace(): void
    {
        $q = $this->consulta('ana@example.com');
        $ajeno = new Bajas($this->bd, str_repeat('z', 40), 'https://x/baja');
        self::assertNull($ajeno->verificar($q['c'], $q['t']));
    }

    public function testPaginaGetNoDaDeBajaYPostSi(): void
    {
        $pagina = new PaginaBaja($this->bajas, new Registro($this->bd));
        $ahora = new \DateTimeImmutable('2026-12-19T10:00:00Z');
        $q = $this->consulta('ana@example.com');

        $r = $pagina->atender('GET', $q, $ahora);
        self::assertSame(200, $r->estado);
        self::assertFalse($this->bajas->estaDadoDeBaja('ana@example.com'));

        $r = $pagina->atender('POST', $q, $ahora);
        self::assertSame(200, $r->estado);
        self::assertTrue($this->bajas->estaDadoDeBaja('ANA@example.com'));
    }

    public function testPaginaRechazaEnlaceFalso(): void
    {
        $pagina = new PaginaBaja($this->bajas, new Registro($this->bd));
        $r = $pagina->atender('POST', ['c' => 'YQ', 't' => 'x'], new \DateTimeImmutable());
        self::assertSame(400, $r->estado);
    }
}
