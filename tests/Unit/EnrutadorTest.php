<?php

declare(strict_types=1);

namespace McpCorreo\Tests\Unit;

use McpCorreo\Aplicacion;
use McpCorreo\Almacen\BaseDatos;
use McpCorreo\Config;
use McpCorreo\Envios\EnviadorSimulado;
use McpCorreo\Web\Enrutador;
use PHPUnit\Framework\TestCase;

final class EnrutadorTest extends TestCase
{
    private const RUTA_MCP = 'ruta-secreta-de-prueba-0123456789abcdef';
    private const RUTA_PANEL = 'panel-de-prueba-1234567890';

    private function app(array $extra = [], ?BaseDatos $bd = null, ?\Closure $registrarError = null): Enrutador
    {
        $config = Config::desdeArreglo($extra + [
            'BAJAS_SECRETO' => str_repeat('s', 40),
            'URL_PUBLICA' => 'https://correo.example.com',
            'MCP_RUTA_SECRETA' => self::RUTA_MCP,
            'MCP_IPS_PERMITIDAS' => '160.79.104.0/21',
            'PANEL_RUTA' => self::RUTA_PANEL,
            'PANEL_USUARIO' => 'ivan',
            'PANEL_CONTRASENA_HASH' => password_hash('x', PASSWORD_BCRYPT, ['cost' => 4]),
        ]);
        return Aplicacion::crear($config, $registrarError, $bd ?? BaseDatos::enMemoria(), new EnviadorSimulado());
    }

    public function testMcpRegistraLasSeisHerramientas(): void
    {
        $sesion = [];
        $cuerpo = json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list']);
        $r = $this->app(['MCP_AUTENTICACION' => 'ninguna'])->atender('POST', '/' . self::RUTA_MCP, '160.79.104.10', null, $cuerpo, [], $sesion);
        $nombres = array_column(json_decode($r->cuerpo, true)['result']['tools'], 'name');
        self::assertSame(['listar_correos', 'leer_correo', 'crear_borrador', 'listar_plantillas', 'solicitar_envio', 'estado_envios'], $nombres);
        self::assertNotContains('enviar_correo', $nombres, 'Claude no tiene herramienta para enviar directo');
    }

    public function testPanelYBajaVanASuDestino(): void
    {
        $sesion = [];
        $app = $this->app();
        $r = $app->atender('GET', '/' . self::RUTA_PANEL, '203.0.113.5', null, '', [], $sesion);
        self::assertStringContainsString('name="contrasena"', $r->cuerpo);
        $r = $app->atender('GET', '/baja?c=x&t=y', '203.0.113.5', null, '', [], $sesion);
        self::assertSame(400, $r->estado);
    }

    public function testRutaDesconocidaNoRevelaNada(): void
    {
        $sesion = [];
        $r = $this->app()->atender('GET', '/cualquier-cosa', '203.0.113.5', null, '', [], $sesion);
        self::assertSame(404, $r->estado);
    }

    public function testUnErrorInternoNoMuestraDetalles(): void
    {
        $sesion = [];
        $errores = [];
        $bd = BaseDatos::enMemoria();
        $app = $this->app([], $bd, static function (\Throwable $e) use (&$errores): void {
            $errores[] = $e;
        });
        $bd->pdo->exec('DROP TABLE intentos_acceso');
        $r = $app->atender('POST', '/' . self::RUTA_PANEL . '/entrar', '203.0.113.5', null, '', ['usuario' => 'x'], $sesion);
        self::assertSame(500, $r->estado);
        self::assertSame('', $r->cuerpo);
        self::assertCount(1, $errores);
    }

    public function testTodaRespuestaLlevaCabecerasDeSeguridad(): void
    {
        $sesion = [];
        $app = $this->app();
        foreach (['/cualquier-cosa', '/.well-known/oauth-authorization-server'] as $ruta) {
            $cabeceras = $app->atender('GET', $ruta, '203.0.113.5', null, '', [], $sesion)->cabeceras;
            self::assertSame("default-src 'none'; form-action 'none'; frame-ancestors 'none'; base-uri 'none'", $cabeceras['Content-Security-Policy'], $ruta);
            self::assertSame('DENY', $cabeceras['X-Frame-Options'], $ruta);
        }
        $panel = $app->atender('GET', '/' . self::RUTA_PANEL, '203.0.113.5', null, '', [], $sesion);
        self::assertStringContainsString("form-action 'self'", $panel->cabeceras['Content-Security-Policy']);
    }

    public function testRutaDePanelCortaSeRechaza(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->app(['PANEL_RUTA' => 'corta']);
    }

    public function testFaltaConfiguracionObligatoria(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('BAJAS_SECRETO');
        Aplicacion::crear(Config::desdeArreglo(['URL_PUBLICA' => 'https://x']), null, BaseDatos::enMemoria());
    }

    public function testSoloElPanelUsaSesion(): void
    {
        $app = $this->app();
        self::assertTrue($app->usaSesion('/' . self::RUTA_PANEL . '/aprobar'));
        self::assertFalse($app->usaSesion('/' . self::RUTA_MCP));
        self::assertFalse($app->usaSesion('/baja?c=x'));
        self::assertFalse($app->usaSesion('/' . self::RUTA_PANEL . 'x'));
    }
}
