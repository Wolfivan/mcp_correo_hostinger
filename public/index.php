<?php

declare(strict_types=1);

use McpCorreo\Aplicacion;
use McpCorreo\Config;

require dirname(__DIR__) . '/vendor/autoload.php';

// El .env vive fuera de public_html. Ruta configurable por variable de entorno.
$rutaEnv = getenv('CONECTOR_ENV_PATH') ?: dirname(__DIR__, 2) . '/conector-correo/.env';

$registrar = static function (\Throwable $e): void {
    // Solo detalle técnico, nunca contenido de correos ni secretos.
    error_log(sprintf('[mcp-correo] %s en %s:%d', $e::class, basename($e->getFile()), $e->getLine()));
};

try {
    $transporte = Aplicacion::crear(Config::desdeArchivo($rutaEnv), $registrar);
} catch (\Throwable $e) {
    $registrar($e);
    http_response_code(503);
    exit;
}

$respuesta = $transporte->atender(
    $_SERVER['REQUEST_METHOD'] ?? 'GET',
    $_SERVER['REQUEST_URI'] ?? '/',
    $_SERVER['REMOTE_ADDR'] ?? '',
    $_SERVER['HTTP_ORIGIN'] ?? null,
    (string) file_get_contents('php://input', false, null, 0, 1_048_577),
);

http_response_code($respuesta->estado);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
foreach ($respuesta->cabeceras as $nombre => $valor) {
    header("{$nombre}: {$valor}");
}
echo $respuesta->cuerpo;
