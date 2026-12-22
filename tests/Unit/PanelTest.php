<?php

declare(strict_types=1);

namespace McpCorreo\Tests\Unit;

use McpCorreo\Almacen\BaseDatos;
use McpCorreo\Almacen\Registro;
use McpCorreo\Buzon\Borrador;
use McpCorreo\Envios\Bajas;
use McpCorreo\Envios\ColaEnvios;
use McpCorreo\Envios\EnviadorSimulado;
use McpCorreo\Plantillas\ImagenesIncrustadas;
use McpCorreo\Seguridad\Acceso;
use McpCorreo\Web\Panel;
use PHPUnit\Framework\TestCase;

final class PanelTest extends TestCase
{
    private const BASE = '/panel-de-prueba-1234567890';

    private BaseDatos $bd;
    private ColaEnvios $cola;
    private EnviadorSimulado $enviador;
    private Panel $panel;
    private \DateTimeImmutable $ahora;
    /** @var array<string, mixed> */
    private array $sesion = [];

    protected function setUp(): void
    {
        $this->bd = BaseDatos::enMemoria();
        $registro = new Registro($this->bd);
        $this->enviador = new EnviadorSimulado();
        $bajas = new Bajas($this->bd, str_repeat('s', 40), 'https://x/baja');
        $this->cola = new ColaEnvios($this->bd, $registro, $bajas, $this->enviador, 20, 15, 'Pie');
        $hash = password_hash('clave-correcta', PASSWORD_BCRYPT, ['cost' => 4]);
        $this->panel = new Panel($this->cola, $registro, new Acceso($this->bd, $registro, 'ivan', $hash), self::BASE);
        $this->ahora = new \DateTimeImmutable('2026-12-19T10:00:00Z');
    }

    private function pedir(string $metodo, string $subruta, array $post = [], string $ip = '203.0.113.5'): \McpCorreo\Mcp\RespuestaHttp
    {
        return $this->panel->atender($metodo, $subruta, $post, $this->sesion, $ip, $this->ahora);
    }

    private function entrar(string $clave = 'clave-correcta', string $ip = '203.0.113.5'): \McpCorreo\Mcp\RespuestaHttp
    {
        $this->pedir('GET', '/');
        return $this->pedir('POST', '/entrar', ['usuario' => 'ivan', 'contrasena' => $clave, 'csrf' => $this->sesion['csrf']], $ip);
    }

    public function testHashEnTextoPlanoSeRechaza(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Acceso($this->bd, new Registro($this->bd), 'ivan', 'clave-en-texto-plano');
    }

    public function testSinSesionMuestraElFormulario(): void
    {
        $r = $this->pedir('GET', '/');
        self::assertStringContainsString('name="contrasena"', $r->cuerpo);
        self::assertStringNotContainsString('Aprobación de envíos</h1>', $r->cuerpo);
    }

    public function testEntrarConClaveCorrecta(): void
    {
        $r = $this->entrar();
        self::assertSame(303, $r->estado);
        self::assertSame('ivan', $this->sesion['panel_usuario']);
        self::assertTrue($this->sesion['regenerar']);
    }

    public function testEntrarSinCsrfFalla(): void
    {
        $this->pedir('GET', '/');
        $r = $this->pedir('POST', '/entrar', ['usuario' => 'ivan', 'contrasena' => 'clave-correcta']);
        self::assertSame(401, $r->estado);
        self::assertArrayNotHasKey('panel_usuario', $this->sesion);
    }

    public function testCincoFallosBloqueanLaIp(): void
    {
        for ($i = 0; $i < 5; $i++) {
            self::assertSame(401, $this->entrar('mala')->estado);
        }
        self::assertSame(429, $this->entrar()->estado, 'Ni con la clave correcta mientras dure el bloqueo');
        self::assertSame(303, $this->entrar('clave-correcta', '198.51.100.7')->estado, 'Otra IP no queda bloqueada');
    }

    public function testElBloqueoVenceALos15Minutos(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->entrar('mala');
        }
        $this->ahora = $this->ahora->modify('+16 minutes');
        self::assertSame(303, $this->entrar()->estado);
    }

    public function testAprobarExigeCsrfYEnvia(): void
    {
        $id = $this->cola->solicitar(new Borrador(['c@example.com'], 'Hola', 'Texto'), null, 'claude', $this->ahora);
        $this->entrar();

        $r = $this->pedir('POST', '/aprobar', ['id' => (string) $id, 'csrf' => 'falso']);
        self::assertSame(403, $r->estado);
        self::assertSame('pendiente', $this->cola->obtener($id)['estado']);

        $r = $this->pedir('POST', '/aprobar', ['id' => (string) $id, 'csrf' => $this->sesion['csrf']]);
        self::assertSame(200, $r->estado);
        self::assertSame('enviado', $this->cola->obtener($id)['estado']);
        self::assertSame('ivan', $this->cola->obtener($id)['aprobado_por']);
        self::assertCount(1, $this->enviador->enviados);
    }

    public function testPendientesSeMuestranEscapados(): void
    {
        $this->cola->solicitar(new Borrador(['c@example.com'], '<img src=x onerror=alert(1)>', '<script>x</script>'), null, 'claude', $this->ahora);
        $this->entrar();
        $r = $this->pedir('GET', '/');
        self::assertStringNotContainsString('<img src=x', $r->cuerpo);
        self::assertStringNotContainsString('<script>x', $r->cuerpo);
        self::assertStringContainsString('&lt;script&gt;', $r->cuerpo);
    }

    public function testPendienteMuestraElNombreDelRemitente(): void
    {
        $this->cola->solicitar(new Borrador(['c@example.com'], 'Hola', 'Texto', null, 'Laura <Gómez>'), null, 'claude', $this->ahora);
        $this->entrar();
        self::assertStringContainsString('De:</strong> Laura &lt;Gómez&gt;', $this->pedir('GET', '/')->cuerpo);
    }

    public function testVistaHtmlVaAislada(): void
    {
        $id = $this->cola->solicitar(new Borrador(['c@example.com'], 'Hola', 'Texto', '<p>Diseño</p>'), 'base', 'claude', $this->ahora);
        self::assertStringNotContainsString('Diseño', $this->pedir('GET', "/ver/{$id}")->cuerpo, 'Sin sesión no se ve');
        $this->entrar();
        $r = $this->pedir('GET', "/ver/{$id}");
        self::assertStringStartsWith('sandbox', $r->cabeceras['Content-Security-Policy']);
    }

    public function testVistaHtmlMuestraLasImagenesDeLaMarca(): void
    {
        $carpeta = sys_get_temp_dir() . '/panel-img-' . bin2hex(random_bytes(4));
        mkdir($carpeta);
        file_put_contents($carpeta . '/logo.png', 'png');
        $hash = password_hash('clave-correcta', PASSWORD_BCRYPT, ['cost' => 4]);
        $registro = new Registro($this->bd);
        $this->panel = new Panel($this->cola, $registro, new Acceso($this->bd, $registro, 'ivan', $hash), self::BASE, new ImagenesIncrustadas($carpeta));
        $id = $this->cola->solicitar(new Borrador(['c@example.com'], 'Hola', 'Texto', '<img src="cid:logo">'), 'base', 'claude', $this->ahora);
        $this->entrar();
        $r = $this->pedir('GET', "/ver/{$id}");
        unlink($carpeta . '/logo.png');
        rmdir($carpeta);
        self::assertStringContainsString('src="data:image/png;base64,' . base64_encode('png') . '"', $r->cuerpo);
    }

    public function testSalir(): void
    {
        $this->entrar();
        $this->pedir('POST', '/salir', ['csrf' => $this->sesion['csrf']]);
        self::assertArrayNotHasKey('panel_usuario', $this->sesion);
    }
}
