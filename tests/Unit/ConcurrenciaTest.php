<?php

declare(strict_types=1);

namespace McpCorreo\Tests\Unit;

use McpCorreo\Almacen\BaseDatos;
use McpCorreo\Almacen\Registro;
use McpCorreo\OAuth\ServidorOAuth;
use McpCorreo\Seguridad\Acceso;
use PHPUnit\Framework\TestCase;

/**
 * Una lectura que queda abierta impide escribir si otra petición escribió en medio ("database is locked").
 * En la entrada eso dejaba intentos fallidos sin contar. Lo encontró OWASP ZAP.
 */
final class ConcurrenciaTest extends TestCase
{
    private const REGRESO = 'https://claude.ai/api/mcp/auth_callback';

    private string $ruta;
    private BaseDatos $bd;
    private Acceso $acceso;
    private \DateTimeImmutable $ahora;

    protected function setUp(): void
    {
        $this->ruta = (string) tempnam(sys_get_temp_dir(), 'conector');
        $this->bd = BaseDatos::abrir($this->ruta);
        $otra = BaseDatos::abrir($this->ruta)->pdo;
        $this->bd->pdo->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [SentenciaConEscrituraAjena::class, [$otra]]);
        $hash = password_hash('clave-correcta', PASSWORD_BCRYPT, ['cost' => 4]);
        $this->acceso = new Acceso($this->bd, new Registro($this->bd), 'persona', $hash);
        $this->ahora = new \DateTimeImmutable('2026-12-19T10:00:00Z');
    }

    protected function tearDown(): void
    {
        unset($this->bd, $this->acceso);
        foreach (['', '-wal', '-shm'] as $sufijo) {
            @unlink($this->ruta . $sufijo);
        }
    }

    public function testLosIntentosFallidosSeCuentanAunqueOtraPeticionEscriba(): void
    {
        for ($i = 0; $i < 5; $i++) {
            self::assertSame(Acceso::INCORRECTO, $this->verificar('mala'));
        }
        self::assertSame(Acceso::BLOQUEADO, $this->verificar('clave-correcta'));
    }

    public function testElFlujoOAuthFuncionaAunqueOtraPeticionEscriba(): void
    {
        $verificador = str_repeat('v', 43);
        $r = $this->pedir('POST', '/oauth/registro', cuerpo: (string) json_encode(['redirect_uris' => [self::REGRESO]]));
        self::assertSame(201, $r->estado);
        $cliente = json_decode($r->cuerpo, true)['client_id'];

        $codigo = 'codigo-de-prueba';
        $this->bd->pdo->prepare('INSERT INTO oauth_codigos (hash, client_id, redireccion, desafio, recurso, familia, vence) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([hash('sha256', $codigo), $cliente, self::REGRESO, self::b64(hash('sha256', $verificador, true)), 'https://x', 'f', '2026-12-20T00:00:00Z']);
        $r = $this->pedir('POST', '/oauth/token', ['grant_type' => 'authorization_code', 'client_id' => $cliente, 'code' => $codigo,
            'redirect_uri' => self::REGRESO, 'code_verifier' => $verificador]);
        self::assertSame(200, $r->estado, $r->cuerpo);

        $renovacion = json_decode($r->cuerpo, true)['refresh_token'];
        $r = $this->pedir('POST', '/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => $cliente, 'refresh_token' => $renovacion]);
        self::assertSame(200, $r->estado, $r->cuerpo);
    }

    /** @param array<string, string> $post */
    private function pedir(string $metodo, string $uri, array $post = [], string $cuerpo = ''): \McpCorreo\Mcp\RespuestaHttp
    {
        $sesion = [];
        $oauth = new ServidorOAuth($this->bd, new Registro($this->bd), $this->acceso, 'https://x', 'ruta', [self::REGRESO]);
        return $oauth->atender($metodo, $uri, $cuerpo, $post, $sesion, '203.0.113.5', $this->ahora);
    }

    private function verificar(string $clave): string
    {
        return $this->acceso->verificar('persona', $clave, true, '203.0.113.5', 'panel', $this->ahora);
    }

    private static function b64(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }
}
