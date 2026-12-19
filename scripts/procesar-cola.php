<?php

declare(strict_types=1);

/**
 * Envía los correos ya aprobados que caben en los límites. Para el cron de Hostinger (hPanel > Avanzado > Cron),
 * por ejemplo cada 10 minutos:
 *
 *   /usr/bin/php /home/<usuario>/conector-correo/scripts/procesar-cola.php /home/<usuario>/conector-correo/.env
 *
 * Solo imprime cantidades; nunca direcciones, contenido ni secretos.
 */

use McpCorreo\Aplicacion;
use McpCorreo\Almacen\BaseDatos;
use McpCorreo\Almacen\Registro;
use McpCorreo\Config;
use McpCorreo\Envios\Bajas;

require dirname(__DIR__) . '/vendor/autoload.php';

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$rutaEnv = $argv[1] ?? (getenv('CONECTOR_ENV_PATH') ?: '');
if ($rutaEnv === '' || !is_file($rutaEnv)) {
    fwrite(STDERR, "Uso: php scripts/procesar-cola.php /ruta/al/.env\n");
    exit(2);
}

$config = Config::desdeArchivo($rutaEnv);
$bd = BaseDatos::abrir($config->texto('DATOS_RUTA'));
$registro = new Registro($bd);
$bajas = new Bajas($bd, $config->texto('BAJAS_SECRETO'), rtrim($config->texto('URL_PUBLICA'), '/') . '/baja');
$cola = Aplicacion::cola($config, $bd, $registro, $bajas);

$r = $cola->procesar(new DateTimeImmutable('now', new DateTimeZone('UTC')));
printf("enviados=%d en_espera=%d fallidos=%d bloqueados=%d\n", $r['enviados'], $r['en_espera'], $r['fallidos'], $r['bloqueados']);
exit($r['fallidos'] > 0 ? 1 : 0);
