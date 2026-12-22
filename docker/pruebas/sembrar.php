<?php

declare(strict_types=1);

// Prepara el conector de pruebas para el escaneo: cliente OAuth, token, sesión del panel y correos pendientes.
// Imprime CLAVE=valor para el plan de ZAP. Los valores mueren con el contenedor.

use McpCorreo\Almacen\BaseDatos;
use McpCorreo\Almacen\Fecha;
use McpCorreo\Config;
use McpCorreo\Envios\Bajas;

require '/app/vendor/autoload.php';

const LOCAL = 'http://127.0.0.1:8080';

/**
 * @param list<string> $cabeceras
 * @return array{estado: int, cabeceras: string, cuerpo: string}
 */
function pedir(string $metodo, string $ruta, string $cuerpo = '', array $cabeceras = []): array
{
    $c = curl_init(LOCAL . $ruta);
    curl_setopt_array($c, [
        CURLOPT_CUSTOMREQUEST => $metodo,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_HTTPHEADER => $cabeceras,
    ] + ($cuerpo !== '' ? [CURLOPT_POSTFIELDS => $cuerpo] : []));
    $r = (string) curl_exec($c);
    $corte = (int) curl_getinfo($c, CURLINFO_HEADER_SIZE);
    return ['estado' => (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE), 'cabeceras' => substr($r, 0, $corte), 'cuerpo' => substr($r, $corte)];
}

function exigir(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        fwrite(STDERR, "sembrar: {$mensaje}\n");
        exit(1);
    }
}

function galleta(string $cabeceras): string
{
    return preg_match_all('/^Set-Cookie: (mcpcorreo=[^;]+)/mi', $cabeceras, $m) ? (string) end($m[1]) : '';
}

for ($i = 0; $i < 30 && pedir('GET', '/')['estado'] !== 404; $i++) {
    sleep(1);
}

$config = Config::desdeArchivo('/tmp/pruebas.env');
$rutaMcp = $config->texto('MCP_RUTA_SECRETA');
$panel = $config->texto('PANEL_RUTA');

// Cliente OAuth por el registro dinámico, y un token de acceso puesto directo en la base.
$r = pedir('POST', '/oauth/registro', '{"client_name":"ZAP","redirect_uris":["https://claude.ai/api/mcp/auth_callback"]}', ['Content-Type: application/json']);
exigir($r['estado'] === 201, 'no se registró el cliente OAuth');
$cliente = json_decode($r['cuerpo'], true)['client_id'];
$token = bin2hex(random_bytes(32));
$bd = BaseDatos::abrir($config->texto('DATOS_RUTA'));
$bd->pdo->prepare("INSERT INTO oauth_tokens (hash, tipo, client_id, recurso, familia, vence) VALUES (?, 'acceso', ?, ?, 'zap', ?)")
    ->execute([hash('sha256', $token), $cliente, $config->texto('URL_PUBLICA') . '/' . $rutaMcp, Fecha::utc(new DateTimeImmutable('+1 day'))]);

// Correos pendientes, para que el panel tenga algo que mostrar.
foreach ([
    ['cuerpo' => 'Hola'],
    ['plantilla' => 'base', 'variables' => ['nombre' => 'Ana', 'mensaje' => 'Hola', 'firma' => 'Equipo']],
] as $n => $extra) {
    $r = pedir('POST', '/' . $rutaMcp, (string) json_encode(['jsonrpc' => '2.0', 'id' => $n, 'method' => 'tools/call', 'params' => [
        'name' => 'solicitar_envio',
        'arguments' => ['para' => "prueba{$n}@example.com", 'asunto' => 'Prueba'] + $extra,
    ]]), ['Content-Type: application/json', "Authorization: Bearer {$token}"]);
    exigir($r['estado'] === 200 && !str_contains($r['cuerpo'], '"isError":true') && !str_contains($r['cuerpo'], '"error"'), 'solicitar_envio falló: ' . $r['cuerpo']);
}

// Sesión del panel.
$r = pedir('GET', "/{$panel}");
exigir(preg_match('/name="csrf" value="([0-9a-f]+)"/', $r['cuerpo'], $m) === 1, 'el panel no respondió');
$r = pedir('POST', "/{$panel}/entrar", http_build_query(['csrf' => $m[1], 'usuario' => $config->texto('PANEL_USUARIO'), 'contrasena' => file_get_contents('/tmp/clave-panel')]), ['Cookie: ' . galleta($r['cabeceras'])]);
exigir($r['estado'] === 303, 'no se pudo entrar al panel');
$sesion = galleta($r['cabeceras']);
exigir(str_contains(pedir('GET', "/{$panel}", '', ["Cookie: {$sesion}"])['cuerpo'], 'Aprobar'), 'la sesión del panel no quedó activa');

$bajas = new Bajas($bd, $config->texto('BAJAS_SECRETO'), '/baja');
$consulta = http_build_query([
    'client_id' => $cliente, 'redirect_uri' => 'https://claude.ai/api/mcp/auth_callback', 'response_type' => 'code',
    'code_challenge' => str_repeat('a', 43), 'code_challenge_method' => 'S256', 'state' => 'x',
]);
foreach ([
    'ZAP_MCP' => '/' . $rutaMcp,
    'ZAP_PANEL' => '/' . $panel,
    'ZAP_BAJA' => $bajas->enlace('zap@example.com'),
    'ZAP_AUTORIZAR' => '/oauth/autorizar?' . $consulta,
    'ZAP_CLIENTE' => $cliente,
    'ZAP_TOKEN' => $token,
    'ZAP_SESION' => $sesion,
] as $clave => $valor) {
    echo "{$clave}={$valor}\n";
}
