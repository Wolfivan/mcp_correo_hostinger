<?php

declare(strict_types=1);

namespace McpCorreo\OAuth;

use McpCorreo\Almacen\BaseDatos;
use McpCorreo\Almacen\Fecha;
use McpCorreo\Almacen\Registro;
use McpCorreo\Mcp\RespuestaHttp;
use McpCorreo\Seguridad\Acceso;
use McpCorreo\Web\Html;

/**
 * Servidor de autorización OAuth 2.1 mínimo para que claude.ai (o Claude Code) use el conector a nombre del dueño.
 *
 *   GET  /.well-known/oauth-authorization-server         metadatos (RFC 8414)
 *   GET  /.well-known/oauth-protected-resource/<ruta>    metadatos del recurso (RFC 9728), solo con la ruta secreta
 *   POST /oauth/registro                                 registro dinámico de cliente público (RFC 7591)
 *   GET  /oauth/autorizar  ·  POST /oauth/autorizar      pantalla de entrada y consentimiento
 *   POST /oauth/token                                    código → tokens, y renovación con rotación
 *
 * Reglas: solo PKCE S256; solo direcciones de regreso de la lista permitida; códigos de un uso que vencen en
 * 5 minutos; tokens opacos guardados como hash; el token de acceso vale 1 hora y el de renovación 30 días y
 * se cambia en cada uso. Un código reutilizado revoca todo lo que se emitió con él.
 */
final class ServidorOAuth
{
    public const ALCANCE = 'correo';
    private const VIDA_CODIGO = '+5 minutes';
    private const VIDA_ACCESO = 3600;
    private const VIDA_RENOVACION = '+30 days';
    private const REGISTROS_POR_IP_HORA = 10;
    private const LOOPBACK = ['localhost', '127.0.0.1', '[::1]'];

    private readonly string $emisor;
    private readonly string $recurso;

    /** @param list<string> $redireccionesPermitidas */
    public function __construct(
        private readonly BaseDatos $bd,
        private readonly Registro $registro,
        private readonly Acceso $acceso,
        string $urlPublica,
        private readonly string $rutaMcp,
        private readonly array $redireccionesPermitidas,
    ) {
        $this->emisor = rtrim($urlPublica, '/');
        if (!str_starts_with($this->emisor, 'https://') && !str_starts_with($this->emisor, 'http://127.0.0.1')) {
            throw new \InvalidArgumentException('URL_PUBLICA debe empezar por https://');
        }
        $this->recurso = $this->emisor . '/' . $rutaMcp;
    }

    public function urlMetadatosRecurso(): string
    {
        return $this->emisor . '/.well-known/oauth-protected-resource/' . $this->rutaMcp;
    }

    /** ¿Esta ruta le toca a OAuth? */
    public function atiende(string $ruta): bool
    {
        return str_starts_with($ruta, '/.well-known/') || str_starts_with($ruta, '/oauth/');
    }

    /**
     * Revisa la cabecera Authorization de una llamada al MCP. Devuelve null si el token sirve, o el 401 que
     * le dice a Claude dónde iniciar sesión.
     */
    public function exigirToken(string $autorizacion, \DateTimeImmutable $ahora): ?RespuestaHttp
    {
        $desafio = 'Bearer resource_metadata="' . $this->urlMetadatosRecurso() . '", scope="' . self::ALCANCE . '"';
        if (!preg_match('/^Bearer\s+([A-Za-z0-9._~+\/-]+=*)$/i', trim($autorizacion), $m)) {
            return new RespuestaHttp(401, '', ['WWW-Authenticate' => $desafio]);
        }
        $st = $this->bd->pdo->prepare("SELECT recurso FROM oauth_tokens WHERE hash = ? AND tipo = 'acceso' AND vence > ?");
        $st->execute([self::hash($m[1]), Fecha::utc($ahora)]);
        $recurso = $st->fetchColumn();
        if ($recurso === false || !hash_equals($this->recurso, (string) $recurso)) {
            return new RespuestaHttp(401, '', ['WWW-Authenticate' => $desafio . ', error="invalid_token"']);
        }
        return null;
    }

    /**
     * @param array<string, mixed> $post
     * @param array<string, mixed> $sesion
     */
    public function atender(string $metodo, string $uri, string $cuerpo, array $post, array &$sesion, string $ip, \DateTimeImmutable $ahora): RespuestaHttp
    {
        $ruta = '/' . trim((string) parse_url($uri, PHP_URL_PATH), '/');
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $consulta);

        return match (true) {
            $ruta === '/.well-known/oauth-authorization-server' && $metodo === 'GET' => $this->json(200, $this->metadatosServidor()),
            $ruta === '/.well-known/oauth-protected-resource/' . $this->rutaMcp && $metodo === 'GET' => $this->json(200, [
                'resource' => $this->recurso,
                'authorization_servers' => [$this->emisor],
                'scopes_supported' => [self::ALCANCE],
                'bearer_methods_supported' => ['header'],
            ]),
            $ruta === '/oauth/registro' && $metodo === 'POST' => $this->registrar($cuerpo, $ip, $ahora),
            $ruta === '/oauth/autorizar' && $metodo === 'GET' => $this->pantallaAutorizar(self::textos($consulta), $sesion, null, 200),
            $ruta === '/oauth/autorizar' && $metodo === 'POST' => $this->autorizar(self::textos($post), $sesion, $ip, $ahora),
            $ruta === '/oauth/token' && $metodo === 'POST' => $this->token(self::textos($post), $ahora),
            default => new RespuestaHttp(404),
        };
    }

    /** @return array<string, mixed> */
    private function metadatosServidor(): array
    {
        return [
            'issuer' => $this->emisor,
            'authorization_endpoint' => $this->emisor . '/oauth/autorizar',
            'token_endpoint' => $this->emisor . '/oauth/token',
            'registration_endpoint' => $this->emisor . '/oauth/registro',
            'scopes_supported' => [self::ALCANCE],
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => ['none'],
            'authorization_response_iss_parameter_supported' => true,
        ];
    }

    // ------------------------------------------------------------------ registro

    private function registrar(string $cuerpo, string $ip, \DateTimeImmutable $ahora): RespuestaHttp
    {
        $st = $this->bd->pdo->prepare('SELECT COUNT(*) FROM oauth_clientes WHERE ip = ? AND creado > ?');
        $st->execute([$ip, Fecha::utc($ahora->modify('-1 hour'))]);
        $registros = (int) $st->fetchColumn();
        $st->closeCursor(); // ver Acceso::verificar
        if ($registros >= self::REGISTROS_POR_IP_HORA) {
            return $this->json(429, ['error' => 'slow_down']);
        }

        $datos = strlen($cuerpo) <= 16_384 ? json_decode($cuerpo, true) : null;
        if (!is_array($datos)) {
            return $this->errorRegistro('El cuerpo debe ser JSON.');
        }
        $redirecciones = $datos['redirect_uris'] ?? null;
        if (!is_array($redirecciones) || $redirecciones === [] || count($redirecciones) > 5) {
            return $this->errorRegistro('redirect_uris debe tener entre 1 y 5 direcciones.', 'invalid_redirect_uri');
        }
        foreach ($redirecciones as $r) {
            if (!is_string($r) || !$this->redireccionPermitida($r)) {
                return $this->errorRegistro('Esa dirección de regreso no está permitida.', 'invalid_redirect_uri');
            }
        }
        $metodo = $datos['token_endpoint_auth_method'] ?? 'none';
        if ($metodo !== 'none') {
            return $this->errorRegistro('Solo se admiten clientes públicos (token_endpoint_auth_method = none).');
        }
        $nombre = is_string($datos['client_name'] ?? null) ? $datos['client_name'] : 'Cliente MCP';
        $nombre = mb_substr((string) preg_replace('/[\x00-\x1F\x7F]/u', '', $nombre), 0, 80) ?: 'Cliente MCP';

        $clientId = self::aleatorio();
        $this->bd->pdo->prepare('INSERT INTO oauth_clientes (client_id, nombre, redirecciones, creado, ip) VALUES (?, ?, ?, ?, ?)')
            ->execute([$clientId, $nombre, json_encode(array_values($redirecciones), JSON_UNESCAPED_SLASHES), Fecha::utc($ahora), $ip]);
        $this->registro->anotar('oauth_registro', 'oauth', null, "{$nombre} {$ip}", $ahora);

        return $this->json(201, [
            'client_id' => $clientId,
            'client_id_issued_at' => $ahora->getTimestamp(),
            'client_name' => $nombre,
            'redirect_uris' => array_values($redirecciones),
            'token_endpoint_auth_method' => 'none',
            'grant_types' => ['authorization_code', 'refresh_token'],
            'response_types' => ['code'],
            'scope' => self::ALCANCE,
        ]);
    }

    private function errorRegistro(string $descripcion, string $error = 'invalid_client_metadata'): RespuestaHttp
    {
        return $this->json(400, ['error' => $error, 'error_description' => $descripcion]);
    }

    // ------------------------------------------------------------------ autorizar

    /** @return array{nombre: string, redirecciones: list<string>}|null */
    private function cliente(string $clientId): ?array
    {
        $st = $this->bd->pdo->prepare('SELECT nombre, redirecciones FROM oauth_clientes WHERE client_id = ?');
        $st->execute([$clientId]);
        $fila = $st->fetch();
        if ($fila === false) {
            return null;
        }
        return ['nombre' => $fila['nombre'], 'redirecciones' => json_decode($fila['redirecciones'], true) ?: []];
    }

    /**
     * Valida los parámetros de la petición de autorización.
     * @param array<string, string> $p
     * @return array{0: ?string, 1: ?string, 2: ?array{nombre: string, redirecciones: list<string>}}
     *         [error que se muestra en pantalla, error que se devuelve a Claude por la redirección, cliente]
     */
    private function validarPeticion(array $p): array
    {
        $cliente = $this->cliente($p['client_id'] ?? '');
        if ($cliente === null) {
            return ['Esta aplicación no está registrada.', null, null];
        }
        if (!$this->redireccionDelCliente($p['redirect_uri'] ?? '', $cliente['redirecciones'])) {
            return ['La dirección de regreso no coincide con la registrada.', null, null];
        }
        if (($p['response_type'] ?? '') !== 'code') {
            return [null, 'unsupported_response_type', $cliente];
        }
        if (($p['code_challenge_method'] ?? '') !== 'S256' || !preg_match('/^[A-Za-z0-9_-]{43}$/', $p['code_challenge'] ?? '')) {
            return [null, 'invalid_request', $cliente];
        }
        if (isset($p['resource']) && rtrim($p['resource'], '/') !== $this->recurso) {
            return [null, 'invalid_target', $cliente];
        }
        return [null, null, $cliente];
    }

    /**
     * @param array<string, string> $p
     * @param array<string, mixed> $sesion
     */
    private function pantallaAutorizar(array $p, array &$sesion, ?string $aviso, int $estado): RespuestaHttp
    {
        [$errorPantalla, $errorRedireccion, $cliente] = $this->validarPeticion($p);
        if ($errorPantalla !== null) {
            return Html::pagina('No se puede autorizar', '<h1>No se puede autorizar</h1><p>' . Html::e($errorPantalla) . '</p>', 400);
        }
        if ($errorRedireccion !== null) {
            return $this->volver($p, ['error' => $errorRedireccion]);
        }

        if (!isset($sesion['csrf']) || !is_string($sesion['csrf'])) {
            $sesion['csrf'] = bin2hex(random_bytes(32));
        }
        $ocultos = '<input type="hidden" name="csrf" value="' . Html::e($sesion['csrf']) . '">';
        foreach (['client_id', 'redirect_uri', 'response_type', 'code_challenge', 'code_challenge_method', 'state', 'resource', 'scope'] as $campo) {
            if (isset($p[$campo])) {
                $ocultos .= '<input type="hidden" name="' . $campo . '" value="' . Html::e($p[$campo]) . '">';
            }
        }
        $destino = (string) parse_url($p['redirect_uri'], PHP_URL_HOST);
        $local = in_array($destino, self::LOOPBACK, true);

        $h = '<h1>Conectar el buzón</h1><div class="tarjeta">'
            . ($aviso !== null ? '<p class="aviso">' . Html::e($aviso) . '</p>' : '')
            . '<p><strong>' . Html::e($cliente['nombre']) . '</strong> pide permiso para leer el buzón, crear borradores '
            . 'y solicitar envíos (cada envío lo apruebas tú en el panel).</p>'
            . '<p class="muted">Al aceptar volverás a <strong>' . Html::e($destino) . '</strong>.'
            . ($local ? ' Es una dirección de tu propio computador: acepta solo si acabas de conectar Claude Code.' : '')
            . '</p><form method="post" action="/oauth/autorizar">' . $ocultos
            . '<label>Usuario<br><input name="usuario" autocomplete="username" required></label><br>'
            . '<label>Contraseña<br><input name="contrasena" type="password" autocomplete="current-password" required></label><br>'
            . '<button class="aprobar" type="submit" name="decision" value="aceptar">Aceptar</button>'
            . '<button class="rechazar" type="submit" name="decision" value="cancelar" formnovalidate>Cancelar</button>'
            . '</form></div>';

        return Html::pagina('Conectar el buzón', $h, $estado, [self::origenCsp($p['redirect_uri'])]);
    }

    /**
     * @param array<string, string> $p
     * @param array<string, mixed> $sesion
     */
    private function autorizar(array $p, array &$sesion, string $ip, \DateTimeImmutable $ahora): RespuestaHttp
    {
        [$errorPantalla, $errorRedireccion] = $this->validarPeticion($p);
        if ($errorPantalla !== null || $errorRedireccion !== null) {
            return $this->pantallaAutorizar($p, $sesion, null, 400);
        }
        $csrfOk = isset($sesion['csrf'], $p['csrf']) && is_string($sesion['csrf']) && hash_equals($sesion['csrf'], $p['csrf']);
        if (($p['decision'] ?? '') === 'cancelar' && $csrfOk) {
            return $this->volver($p, ['error' => 'access_denied']);
        }

        $resultado = $this->acceso->verificar($p['usuario'] ?? '', $p['contrasena'] ?? '', $csrfOk, $ip, 'oauth', $ahora);
        if ($resultado === Acceso::BLOQUEADO) {
            return $this->pantallaAutorizar($p, $sesion, 'Demasiados intentos. Espera 15 minutos.', 429);
        }
        if ($resultado !== Acceso::OK) {
            return $this->pantallaAutorizar($p, $sesion, 'Usuario o contraseña incorrectos.', 401);
        }

        $codigo = self::aleatorio();
        $this->bd->pdo->prepare('INSERT INTO oauth_codigos (hash, client_id, redireccion, desafio, recurso, familia, vence) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([self::hash($codigo), $p['client_id'], $p['redirect_uri'], $p['code_challenge'], $this->recurso,
                self::aleatorio(), Fecha::utc($ahora->modify(self::VIDA_CODIGO))]);
        $sesion['csrf'] = bin2hex(random_bytes(32));
        $this->registro->anotar('oauth_autorizado', $this->acceso->usuario, null, (string) parse_url($p['redirect_uri'], PHP_URL_HOST), $ahora);

        return $this->volver($p, ['code' => $codigo]);
    }

    /**
     * @param array<string, string> $p
     * @param array<string, string> $datos
     */
    private function volver(array $p, array $datos): RespuestaHttp
    {
        if (isset($p['state'])) {
            $datos['state'] = $p['state'];
        }
        $datos['iss'] = $this->emisor;
        $url = $p['redirect_uri'] . (str_contains($p['redirect_uri'], '?') ? '&' : '?') . http_build_query($datos, '', '&', PHP_QUERY_RFC3986);
        return new RespuestaHttp(303, '', ['Location' => $url]);
    }

    // ------------------------------------------------------------------ token

    /** @param array<string, string> $p */
    private function token(array $p, \DateTimeImmutable $ahora): RespuestaHttp
    {
        $clientId = $p['client_id'] ?? '';
        if ($this->cliente($clientId) === null) {
            return $this->json(401, ['error' => 'invalid_client']);
        }
        $this->limpiarVencidos($ahora);

        return match ($p['grant_type'] ?? '') {
            'authorization_code' => $this->canjearCodigo($p, $clientId, $ahora),
            'refresh_token' => $this->renovar($p, $clientId, $ahora),
            default => $this->json(400, ['error' => 'unsupported_grant_type']),
        };
    }

    /** @param array<string, string> $p */
    private function canjearCodigo(array $p, string $clientId, \DateTimeImmutable $ahora): RespuestaHttp
    {
        $hash = self::hash($p['code'] ?? '');
        $st = $this->bd->pdo->prepare('SELECT * FROM oauth_codigos WHERE hash = ?');
        $st->execute([$hash]);
        $codigo = $st->fetch();
        $st->closeCursor();
        if ($codigo === false || $codigo['client_id'] !== $clientId || $codigo['vence'] <= Fecha::utc($ahora)) {
            return $this->json(400, ['error' => 'invalid_grant']);
        }
        // Un código se usa una sola vez. Si alguien lo repite, se revoca todo lo emitido con él.
        $usar = $this->bd->pdo->prepare('UPDATE oauth_codigos SET usado = 1 WHERE hash = ? AND usado = 0');
        $usar->execute([$hash]);
        if ($usar->rowCount() !== 1) {
            $this->bd->pdo->prepare('DELETE FROM oauth_tokens WHERE familia = ?')->execute([$codigo['familia']]);
            $this->registro->anotar('oauth_codigo_repetido', 'oauth', null, $clientId, $ahora);
            return $this->json(400, ['error' => 'invalid_grant']);
        }
        if (($p['redirect_uri'] ?? '') !== $codigo['redireccion']) {
            return $this->json(400, ['error' => 'invalid_grant']);
        }
        $verificador = $p['code_verifier'] ?? '';
        if (
            !preg_match('/^[A-Za-z0-9._~-]{43,128}$/', $verificador)
            || !hash_equals($codigo['desafio'], self::b64(hash('sha256', $verificador, true)))
        ) {
            return $this->json(400, ['error' => 'invalid_grant']);
        }
        if (isset($p['resource']) && rtrim($p['resource'], '/') !== $codigo['recurso']) {
            return $this->json(400, ['error' => 'invalid_target']);
        }
        return $this->emitir($clientId, $codigo['recurso'], $codigo['familia'], $ahora);
    }

    /** @param array<string, string> $p */
    private function renovar(array $p, string $clientId, \DateTimeImmutable $ahora): RespuestaHttp
    {
        $hash = self::hash($p['refresh_token'] ?? '');
        $st = $this->bd->pdo->prepare("SELECT * FROM oauth_tokens WHERE hash = ? AND tipo = 'renovacion'");
        $st->execute([$hash]);
        $token = $st->fetch();
        $st->closeCursor();
        if ($token === false || $token['client_id'] !== $clientId || $token['vence'] <= Fecha::utc($ahora)) {
            return $this->json(400, ['error' => 'invalid_grant']);
        }
        // Rotación: el token de renovación usado deja de servir, junto con los accesos anteriores de su familia.
        $borrar = $this->bd->pdo->prepare('DELETE FROM oauth_tokens WHERE hash = ?');
        $borrar->execute([$hash]);
        if ($borrar->rowCount() !== 1) {
            return $this->json(400, ['error' => 'invalid_grant']);
        }
        $this->bd->pdo->prepare("DELETE FROM oauth_tokens WHERE familia = ? AND tipo = 'acceso'")->execute([$token['familia']]);
        return $this->emitir($clientId, $token['recurso'], $token['familia'], $ahora);
    }

    private function emitir(string $clientId, string $recurso, string $familia, \DateTimeImmutable $ahora): RespuestaHttp
    {
        $acceso = self::aleatorio();
        $renovacion = self::aleatorio();
        $insertar = $this->bd->pdo->prepare('INSERT INTO oauth_tokens (hash, tipo, client_id, recurso, familia, vence) VALUES (?, ?, ?, ?, ?, ?)');
        $insertar->execute([self::hash($acceso), 'acceso', $clientId, $recurso, $familia, Fecha::utc($ahora->modify('+' . self::VIDA_ACCESO . ' seconds'))]);
        $insertar->execute([self::hash($renovacion), 'renovacion', $clientId, $recurso, $familia, Fecha::utc($ahora->modify(self::VIDA_RENOVACION))]);

        return $this->json(200, [
            'access_token' => $acceso,
            'token_type' => 'Bearer',
            'expires_in' => self::VIDA_ACCESO,
            'refresh_token' => $renovacion,
            'scope' => self::ALCANCE,
        ]);
    }

    private function limpiarVencidos(\DateTimeImmutable $ahora): void
    {
        $f = Fecha::utc($ahora);
        $this->bd->pdo->prepare('DELETE FROM oauth_tokens WHERE vence <= ?')->execute([$f]);
        $this->bd->pdo->prepare('DELETE FROM oauth_codigos WHERE vence <= ?')->execute([Fecha::utc($ahora->modify('-1 day'))]);
    }

    // ------------------------------------------------------------------ direcciones de regreso

    /** ¿La dirección está en la lista del .env? Las de loopback (Claude Code) se comparan sin el puerto. */
    private function redireccionPermitida(string $uri): bool
    {
        return $this->redireccionDelCliente($uri, $this->redireccionesPermitidas);
    }

    /** @param list<string> $lista */
    private function redireccionDelCliente(string $uri, array $lista): bool
    {
        if ($uri === '' || strlen($uri) > 300 || str_contains($uri, '#')) {
            return false;
        }
        foreach ($lista as $permitida) {
            if (hash_equals($permitida, $uri)) {
                return true;
            }
            $a = parse_url($uri);
            $b = parse_url($permitida);
            if (
                is_array($a) && is_array($b) && ($a['scheme'] ?? '') === 'http' && ($b['scheme'] ?? '') === 'http'
                && in_array($a['host'] ?? '', self::LOOPBACK, true) && $a['host'] === ($b['host'] ?? null)
                && ($a['path'] ?? '') === ($b['path'] ?? '') && !isset($a['query'], $a['user'], $a['pass'])
            ) {
                return true;
            }
        }
        return false;
    }

    private static function origenCsp(string $uri): string
    {
        $u = parse_url($uri);
        $origen = ($u['scheme'] ?? 'https') . '://' . ($u['host'] ?? '');
        return in_array($u['host'] ?? '', self::LOOPBACK, true) ? $origen . ':*' : $origen . (isset($u['port']) ? ':' . $u['port'] : '');
    }

    // ------------------------------------------------------------------ utilidades

    /**
     * @param array<mixed> $datos
     * @return array<string, string> solo los valores de texto
     */
    private static function textos(array $datos): array
    {
        return array_filter($datos, static fn ($v, $k): bool => is_string($k) && is_string($v) && strlen($v) <= 2048, ARRAY_FILTER_USE_BOTH);
    }

    /** @param array<string, mixed> $datos */
    private function json(int $estado, array $datos): RespuestaHttp
    {
        return new RespuestaHttp($estado, json_encode($datos, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), [
            'Content-Type' => 'application/json; charset=utf-8',
            'Cache-Control' => 'no-store',
            'Pragma' => 'no-cache',
        ]);
    }

    private static function aleatorio(): string
    {
        return self::b64(random_bytes(32));
    }

    private static function hash(string $valor): string
    {
        return hash('sha256', $valor);
    }

    private static function b64(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
