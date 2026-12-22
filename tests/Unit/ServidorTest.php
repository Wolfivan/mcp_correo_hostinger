<?php

declare(strict_types=1);

namespace McpCorreo\Tests\Unit;

use McpCorreo\Buzon\BuzonSimulado;
use McpCorreo\Herramientas\CrearBorrador;
use McpCorreo\Herramientas\LeerCorreo;
use McpCorreo\Herramientas\ListarCorreos;
use McpCorreo\Mcp\Servidor;
use PHPUnit\Framework\TestCase;

final class ServidorTest extends TestCase
{
    private Servidor $servidor;

    protected function setUp(): void
    {
        $buzon = BuzonSimulado::conEjemplos();
        $this->servidor = new Servidor([new ListarCorreos($buzon), new LeerCorreo($buzon), new CrearBorrador($buzon)]);
    }

    private function pedir(string $metodo, array $params = [], int|string|null $id = 1): ?array
    {
        $mensaje = ['jsonrpc' => '2.0', 'method' => $metodo, 'params' => $params];
        if ($id !== null) {
            $mensaje['id'] = $id;
        }
        return $this->servidor->manejar(json_encode($mensaje));
    }

    public function testInitializeNegociaLaVersionPedida(): void
    {
        $r = $this->pedir('initialize', ['protocolVersion' => '2025-06-18', 'capabilities' => [], 'clientInfo' => ['name' => 't', 'version' => '1']]);
        self::assertSame('2025-06-18', $r['result']['protocolVersion']);
        self::assertSame('mcp-correo-hostinger', $r['result']['serverInfo']['name']);
        self::assertArrayHasKey('tools', $r['result']['capabilities']);
    }

    public function testInitializeConVersionDesconocidaOfreceLaMasReciente(): void
    {
        $r = $this->pedir('initialize', ['protocolVersion' => '1999-01-01']);
        self::assertSame(Servidor::VERSIONES_SOPORTADAS[0], $r['result']['protocolVersion']);
    }

    public function testNotificacionNoTieneRespuesta(): void
    {
        self::assertNull($this->pedir('notifications/initialized', [], null));
    }

    public function testToolsListMuestraLasTresHerramientas(): void
    {
        $nombres = array_column($this->pedir('tools/list')['result']['tools'], 'name');
        self::assertSame(['listar_correos', 'leer_correo', 'crear_borrador'], $nombres);
    }

    public function testListarCorreosDevuelveDelMasRecienteAlMasAntiguo(): void
    {
        $r = $this->pedir('tools/call', ['name' => 'listar_correos', 'arguments' => ['limite' => 2]]);
        self::assertFalse($r['result']['isError']);
        $datos = json_decode($r['result']['content'][0]['text'], true);
        self::assertSame([3, 2], array_column($datos['correos'], 'uid'));
    }

    public function testListarSoloNoLeidos(): void
    {
        $r = $this->pedir('tools/call', ['name' => 'listar_correos', 'arguments' => ['solo_no_leidos' => true]]);
        $datos = json_decode($r['result']['content'][0]['text'], true);
        self::assertSame([3], array_column($datos['correos'], 'uid'));
    }

    public function testLeerCorreoAgregaElAvisoDeContenidoExterno(): void
    {
        $r = $this->pedir('tools/call', ['name' => 'leer_correo', 'arguments' => ['uid' => 1]]);
        $texto = $r['result']['content'][0]['text'];
        self::assertStringStartsWith(LeerCorreo::AVISO, $texto);
        self::assertStringContainsString('requisitos.pdf', $texto);
    }

    /** @return iterable<string, array{string, array<string, mixed>}> */
    public static function argumentosInvalidos(): iterable
    {
        yield 'límite demasiado alto' => ['listar_correos', ['limite' => 500]];
        yield 'límite como texto' => ['listar_correos', ['limite' => '10']];
        yield 'carpeta con caracteres raros' => ['listar_correos', ['carpeta' => "INBOX\r\nA001 LOGOUT"]];
        yield 'uid faltante' => ['leer_correo', []];
        yield 'uid inexistente' => ['leer_correo', ['uid' => 999]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('argumentosInvalidos')]
    public function testArgumentosInvalidosSeDevuelvenComoErrorDeHerramienta(string $herramienta, array $args): void
    {
        $r = $this->pedir('tools/call', ['name' => $herramienta, 'arguments' => $args]);
        self::assertTrue($r['result']['isError']);
    }

    public function testHerramientaDesconocida(): void
    {
        self::assertSame(-32602, $this->pedir('tools/call', ['name' => 'borrar_todo'])['error']['code']);
    }

    public function testMetodoDesconocido(): void
    {
        self::assertSame(-32601, $this->pedir('resources/list')['error']['code']);
    }

    public function testJsonRoto(): void
    {
        self::assertSame(-32700, $this->servidor->manejar('{no es json')['error']['code']);
    }

    public function testLotesNoSoportados(): void
    {
        self::assertSame(-32600, $this->servidor->manejar('[{"jsonrpc":"2.0","id":1,"method":"ping"}]')['error']['code']);
    }

    public function testErrorInternoNoFiltraDetalles(): void
    {
        $rota = new class implements \McpCorreo\Herramientas\Herramienta {
            public function nombre(): string
            {
                return 'rota';
            }
            public function descripcion(): string
            {
                return '';
            }
            public function esquemaEntrada(): array
            {
                return ['type' => 'object'];
            }
            public function ejecutar(array $argumentos): string
            {
                throw new \RuntimeException('clave=secreta');
            }
        };
        $registrado = null;
        $servidor = new Servidor([$rota], function (\Throwable $e) use (&$registrado): void {
            $registrado = $e;
        });
        $r = $servidor->manejar('{"jsonrpc":"2.0","id":7,"method":"tools/call","params":{"name":"rota"}}');
        self::assertSame(-32603, $r['error']['code']);
        self::assertStringNotContainsString('secreta', json_encode($r));
        self::assertInstanceOf(\RuntimeException::class, $registrado);
    }

    public function testBuzonCaidoSeInformaComoErrorDeHerramienta(): void
    {
        $caido = new class implements \McpCorreo\Buzon\BuzonInterface {
            public function listar(string $carpeta, int $limite, bool $soloNoLeidos): array
            {
                throw new \McpCorreo\Buzon\BuzonNoDisponible('El buzón no respondió.', 0, new \RuntimeException('auth failed for comercial@example.com'));
            }
            public function leer(string $carpeta, int $uid): ?\McpCorreo\Buzon\Correo
            {
                return null;
            }
            public function guardarBorrador(\McpCorreo\Buzon\Borrador $borrador): string
            {
                return '';
            }
        };
        $registrado = null;
        $servidor = new Servidor([new ListarCorreos($caido)], function (\Throwable $e) use (&$registrado): void {
            $registrado = $e;
        });
        $r = $servidor->manejar('{"jsonrpc":"2.0","id":1,"method":"tools/call","params":{"name":"listar_correos"}}');
        self::assertTrue($r['result']['isError']);
        self::assertStringNotContainsString('comercial@', json_encode($r));
        self::assertNotNull($registrado);
    }
}
