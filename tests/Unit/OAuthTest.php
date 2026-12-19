<?php

declare(strict_types=1);

namespace McpCorreo\Tests\Unit;

use McpCorreo\Aplicacion;
use McpCorreo\Almacen\BaseDatos;
use McpCorreo\Config;
use McpCorreo\Envios\EnviadorSimulado;
use McpCorreo\Mcp\RespuestaHttp;
use McpCorreo\Web\Enrutador;
use PHPUnit\Framework\TestCase;

/** Flujo OAuth completo, tal como lo hace claude.ai: 401 → metadatos → registro → autorizar → token → MCP → renovar. */
final class OAuthTest extends TestCase
{
    private const URL = 'https://correo.example.com';
    private const RUTA_MCP = 'ruta-secreta-de-prueba-0123456789abcdef';
    private const REGRESO = 'https://claude.ai/api/mcp/auth_callback';
    private const IP_ANTHROPIC = '160.79.104.10';
    private const IP_IVAN = '203.0.113.5';

    private Enrutador $app;
    /** @var array<string, mixed> */
    private array $sesion = [];
    private string $verificador;
    private string $desafio;

    protected function setUp(): void
    {
        $this->app = Aplicacion::crear(Config::desdeArreglo([
            'BAJAS_SECRETO' => str_repeat('s', 40),
            'URL_PUBLICA' => self::URL,
            'MCP_RUTA_SECRETA' => self::RUTA_MCP,
            'MCP_IPS_PERMITIDAS' => '160.79.104.0/21',
            'PANEL_RUTA' => 'panel-de-prueba-1234567890',
            'PANEL_USUARIO' => 'ivan',
            'PANEL_CONTRASENA_HASH' => password_hash('clave-correcta', PASSWORD_BCRYPT, ['cost' => 4]),
        ]), null, BaseDatos::enMemoria(), new EnviadorSimulado());
        $this->verificador = rtrim(strtr(base64_encode(random_bytes(40)), '+/', '-_'), '=');
        $this->desafio = rtrim(strtr(base64_encode(hash('sha256', $this->verificador, true)), '+/', '-_'), '=');
    }

    private function pedir(string $metodo, string $uri, string $cuerpo = '', array $post = [], string $ip = self::IP_ANTHROPIC, string $autorizacion = ''): RespuestaHttp
    {
        return $this->app->atender($metodo, $uri, $ip, null, $cuerpo, $post, $this->sesion, $autorizacion);
    }

    private function json(RespuestaHttp $r): array
    {
        return json_decode($r->cuerpo, true, flags: JSON_THROW_ON_ERROR);
    }

    private function mcp(string $token): RespuestaHttp
    {
        return $this->pedir('POST', '/' . self::RUTA_MCP, '{"jsonrpc":"2.0","id":1,"method":"tools/list"}', autorizacion: $token === '' ? '' : "Bearer {$token}");
    }

    private function registrar(string $regreso = self::REGRESO): string
    {
        $r = $this->pedir('POST', '/oauth/registro', json_encode(['client_name' => 'Claude', 'redirect_uris' => [$regreso], 'token_endpoint_auth_method' => 'none']));
        self::assertSame(201, $r->estado, $r->cuerpo);
        return $this->json($r)['client_id'];
    }

    /** @return array<string, string> */
    private function parametros(string $clientId, string $regreso = self::REGRESO): array
    {
        return ['response_type' => 'code', 'client_id' => $clientId, 'redirect_uri' => $regreso, 'code_challenge' => $this->desafio,
            'code_challenge_method' => 'S256', 'state' => 'estado-123', 'resource' => self::URL . '/' . self::RUTA_MCP, 'scope' => 'correo'];
    }

    /** @return array<string, string> parámetros con los que volvió el navegador */
    private function autorizar(string $clientId, string $clave = 'clave-correcta', string $regreso = self::REGRESO): array
    {
        $p = $this->parametros($clientId, $regreso);
        $r = $this->pedir('GET', '/oauth/autorizar?' . http_build_query($p), ip: self::IP_IVAN);
        self::assertSame(200, $r->estado, $r->cuerpo);
        $r = $this->pedir('POST', '/oauth/autorizar', post: $p + ['usuario' => 'ivan', 'contrasena' => $clave, 'csrf' => $this->sesion['csrf'], 'decision' => 'aceptar'], ip: self::IP_IVAN);
        if ($r->estado !== 303) {
            return ['estado_http' => (string) $r->estado];
        }
        self::assertStringStartsWith($regreso . '?', $r->cabeceras['Location']);
        parse_str((string) parse_url($r->cabeceras['Location'], PHP_URL_QUERY), $q);
        return $q;
    }

    private function canjear(string $clientId, string $codigo, ?string $verificador = null): RespuestaHttp
    {
        return $this->pedir('POST', '/oauth/token', post: ['grant_type' => 'authorization_code', 'code' => $codigo, 'client_id' => $clientId,
            'redirect_uri' => self::REGRESO, 'code_verifier' => $verificador ?? $this->verificador, 'resource' => self::URL . '/' . self::RUTA_MCP]);
    }

    public function testFlujoCompleto(): void
    {
        // 1. Sin token: 401 con la dirección de los metadatos.
        $r = $this->mcp('');
        self::assertSame(401, $r->estado);
        self::assertStringContainsString('resource_metadata="' . self::URL . '/.well-known/oauth-protected-resource/' . self::RUTA_MCP . '"', $r->cabeceras['WWW-Authenticate']);

        // 2. Metadatos.
        $recurso = $this->json($this->pedir('GET', '/.well-known/oauth-protected-resource/' . self::RUTA_MCP));
        self::assertSame(self::URL . '/' . self::RUTA_MCP, $recurso['resource']);
        self::assertSame([self::URL], $recurso['authorization_servers']);
        $servidor = $this->json($this->pedir('GET', '/.well-known/oauth-authorization-server'));
        self::assertSame(['S256'], $servidor['code_challenge_methods_supported']);
        self::assertSame(self::URL . '/oauth/registro', $servidor['registration_endpoint']);

        // 3-5. Registro, autorización y canje.
        $clientId = $this->registrar();
        $q = $this->autorizar($clientId);
        self::assertSame('estado-123', $q['state']);
        self::assertSame(self::URL, $q['iss']);
        $tokens = $this->json($this->canjear($clientId, $q['code']));
        self::assertSame('Bearer', $tokens['token_type']);

        // 6. El MCP responde con el token.
        $r = $this->mcp($tokens['access_token']);
        self::assertSame(200, $r->estado);
        self::assertArrayHasKey('tools', $this->json($r)['result']);

        // 7. Renovación con rotación: el token viejo deja de servir.
        $nuevos = $this->json($this->pedir('POST', '/oauth/token', post: ['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'], 'client_id' => $clientId]));
        self::assertNotSame($tokens['refresh_token'], $nuevos['refresh_token']);
        self::assertSame(401, $this->mcp($tokens['access_token'])->estado);
        self::assertSame(200, $this->mcp($nuevos['access_token'])->estado);
        $r = $this->pedir('POST', '/oauth/token', post: ['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'], 'client_id' => $clientId]);
        self::assertSame('invalid_grant', $this->json($r)['error']);
    }

    public function testMetadatosDelRecursoSoloConLaRutaSecreta(): void
    {
        self::assertSame(404, $this->pedir('GET', '/.well-known/oauth-protected-resource')->estado);
        self::assertSame(404, $this->pedir('GET', '/.well-known/oauth-protected-resource/otra')->estado);
    }

    public function testTokenFalsoOVencido(): void
    {
        $r = $this->mcp('inventado');
        self::assertSame(401, $r->estado);
        self::assertStringContainsString('invalid_token', $r->cabeceras['WWW-Authenticate']);
    }

    public function testLaIpSigueFiltrandoAntesDelToken(): void
    {
        $r = $this->pedir('POST', '/' . self::RUTA_MCP, '{}', ip: self::IP_IVAN);
        self::assertSame(403, $r->estado);
    }

    public function testRegistroRechazaRegresosNoPermitidos(): void
    {
        foreach (['https://atacante.example/callback', 'https://claude.ai/otra', 'javascript:alert(1)', 'http://localhost/otra'] as $regreso) {
            $r = $this->pedir('POST', '/oauth/registro', json_encode(['redirect_uris' => [$regreso]]));
            self::assertSame(400, $r->estado, $regreso);
        }
        $r = $this->pedir('POST', '/oauth/registro', json_encode(['redirect_uris' => [self::REGRESO], 'token_endpoint_auth_method' => 'client_secret_basic']));
        self::assertSame(400, $r->estado);
    }

    public function testRegistroLimitadoPorIp(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->registrar();
        }
        $r = $this->pedir('POST', '/oauth/registro', json_encode(['redirect_uris' => [self::REGRESO]]));
        self::assertSame(429, $r->estado);
    }

    public function testClaudeCodeConPuertoVariable(): void
    {
        $clientId = $this->registrar('http://localhost/callback');
        $q = $this->autorizar($clientId, regreso: 'http://localhost:51234/callback');
        self::assertArrayHasKey('code', $q);
    }

    public function testRegresoDistintoAlRegistradoNoRedirige(): void
    {
        $clientId = $this->registrar();
        $p = ['redirect_uri' => 'https://atacante.example/cb'] + $this->parametros($clientId);
        $r = $this->pedir('GET', '/oauth/autorizar?' . http_build_query($p), ip: self::IP_IVAN);
        self::assertSame(400, $r->estado);
        self::assertArrayNotHasKey('Location', $r->cabeceras);
    }

    public function testSinPkceVuelveConError(): void
    {
        $clientId = $this->registrar();
        $p = ['code_challenge_method' => 'plain'] + $this->parametros($clientId);
        $r = $this->pedir('GET', '/oauth/autorizar?' . http_build_query($p), ip: self::IP_IVAN);
        self::assertSame(303, $r->estado);
        self::assertStringContainsString('error=invalid_request', $r->cabeceras['Location']);
    }

    public function testClaveIncorrectaNoEntregaCodigo(): void
    {
        $clientId = $this->registrar();
        self::assertSame(['estado_http' => '401'], $this->autorizar($clientId, 'mala'));
    }

    public function testCancelar(): void
    {
        $clientId = $this->registrar();
        $p = $this->parametros($clientId);
        $this->pedir('GET', '/oauth/autorizar?' . http_build_query($p), ip: self::IP_IVAN);
        $r = $this->pedir('POST', '/oauth/autorizar', post: $p + ['csrf' => $this->sesion['csrf'], 'decision' => 'cancelar'], ip: self::IP_IVAN);
        self::assertStringContainsString('error=access_denied', $r->cabeceras['Location']);
    }

    public function testPantallaPermiteVolverAClaudeEnLaCsp(): void
    {
        $clientId = $this->registrar();
        $r = $this->pedir('GET', '/oauth/autorizar?' . http_build_query($this->parametros($clientId)), ip: self::IP_IVAN);
        self::assertStringContainsString("form-action 'self' https://claude.ai", $r->cabeceras['Content-Security-Policy']);
        self::assertStringContainsString('claude.ai', $r->cuerpo);
    }

    public function testVerificadorPkceIncorrecto(): void
    {
        $clientId = $this->registrar();
        $q = $this->autorizar($clientId);
        $r = $this->canjear($clientId, $q['code'], str_repeat('a', 43));
        self::assertSame('invalid_grant', $this->json($r)['error']);
    }

    public function testCodigoRepetidoRevocaLosTokens(): void
    {
        $clientId = $this->registrar();
        $q = $this->autorizar($clientId);
        $tokens = $this->json($this->canjear($clientId, $q['code']));
        self::assertSame(400, $this->canjear($clientId, $q['code'])->estado);
        self::assertSame(401, $this->mcp($tokens['access_token'])->estado, 'El código robado invalida lo emitido');
    }

    public function testCodigoDeOtroCliente(): void
    {
        $a = $this->registrar();
        $b = $this->registrar();
        $q = $this->autorizar($a);
        self::assertSame(400, $this->canjear($b, $q['code'])->estado);
    }

    public function testTipoDeConcesionNoSoportado(): void
    {
        $clientId = $this->registrar();
        $r = $this->pedir('POST', '/oauth/token', post: ['grant_type' => 'client_credentials', 'client_id' => $clientId]);
        self::assertSame('unsupported_grant_type', $this->json($r)['error']);
    }
}
