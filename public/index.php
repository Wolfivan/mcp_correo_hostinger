<?php

declare(strict_types=1);

use McpCorreo\Aplicacion;
use McpCorreo\Config;

require_once dirname(__DIR__) . '/vendor/autoload.php';

// El .env vive fuera de public_html. Ruta configurable por variable de entorno.
$rutaEnv = getenv('CONECTOR_ENV_PATH') ?: dirname(__DIR__, 2) . '/conector-correo/.env';

ini_set('display_errors', '0');

$registrar = static function (\Throwable $e): void {
    // Solo detalle técnico, nunca contenido de correos ni secretos.
    error_log(sprintf('[mcp-correo] %s en %s:%d', $e::class, basename($e->getFile()), $e->getLine()));
};

try {
    $app = Aplicacion::crear(Config::desdeArchivo($rutaEnv), $registrar);
} catch (\Throwable $e) {
    $registrar($e);
    http_response_code(503);
    exit;
}

$uri = $_SERVER['REQUEST_URI'] ?? '/';
$sesion = [];
if ($app->usaSesion($uri)) {
    session_name('mcpcorreo');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Strict']);
    ini_set('session.use_strict_mode', '1');
    session_start();
    $sesion = $_SESSION;
}

$respuesta = $app->atender(
    $_SERVER['REQUEST_METHOD'] ?? 'GET',
    $uri,
    $_SERVER['REMOTE_ADDR'] ?? '',
    $_SERVER['HTTP_ORIGIN'] ?? null,
    (string) file_get_contents('php://input', false, null, 0, 1_048_577),
    $_POST,
    $sesion,
    (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''),
);

if (session_status() === PHP_SESSION_ACTIVE) {
    $regenerar = !empty($sesion['regenerar']);
    unset($sesion['regenerar']);
    $_SESSION = $sesion;
    if ($regenerar) {
        session_regenerate_id(true);
    }
    session_write_close();
}

http_response_code($respuesta->estado);
header_remove('X-Powered-By');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
header('Strict-Transport-Security: max-age=31536000');
foreach ($respuesta->cabeceras as $nombre => $valor) {
    header("{$nombre}: {$valor}");
}
// El cuerpo ya viene armado: el HTML escapa cada dato con Html::e() y lo demás es JSON.
echo $respuesta->cuerpo; // nosemgrep: php.lang.security.injection.echoed-request.echoed-request
