<?php

/**
 * Prueba de conexión al buzón real, solo lectura salvo que pidas --borrador.
 *
 *   php scripts/probar-buzon.php /ruta/fuera/del/repo/.env
 *   php scripts/probar-buzon.php /ruta/.env --borrador tu-correo@dominio.com
 *
 * Muestra las carpetas, los 5 correos más recientes (sin contenido) y, con
 * --borrador, guarda un borrador de prueba dirigido a la dirección indicada.
 * No imprime contraseñas ni contenido de correos.
 */

declare(strict_types=1);

use McpCorreo\Buzon\Borrador;
use McpCorreo\Buzon\BuzonImap;
use McpCorreo\Buzon\BuzonNoDisponible;
use McpCorreo\Config;

require dirname(__DIR__) . '/vendor/autoload.php';

$rutaEnv = $argv[1] ?? '';
if ($rutaEnv === '' || !is_file($rutaEnv)) {
    fwrite(STDERR, "Uso: php scripts/probar-buzon.php /ruta/al/.env [--borrador destino@dominio]\n");
    exit(2);
}

$buzon = BuzonImap::desdeConfig(Config::desdeArchivo($rutaEnv));

try {
    echo "Carpetas del buzón:\n";
    foreach ($buzon->carpetas() as $carpeta) {
        echo "  - {$carpeta}\n";
    }

    echo "\nÚltimos 5 correos de INBOX:\n";
    foreach ($buzon->listar('INBOX', 5, false) as $correo) {
        printf("  #%d  %s  %s  %s\n", $correo->uid, $correo->fecha->format('Y-m-d H:i'), $correo->remitente, $correo->leido ? '' : '(no leído)');
    }

    if (($argv[2] ?? '') === '--borrador' && isset($argv[3])) {
        $carpeta = $buzon->guardarBorrador(new Borrador(
            [$argv[3]],
            'Prueba del conector MCP',
            "Este es un borrador de prueba creado por el conector.\nNo se ha enviado.",
        ));
        echo "\nBorrador de prueba guardado en {$carpeta}. Revísalo en el webmail y bórralo.\n";
    }

    echo "\nConexión correcta.\n";
} catch (BuzonNoDisponible $e) {
    fwrite(STDERR, "\nNo se pudo usar el buzón: {$e->getMessage()}\n");
    $causa = $e->getPrevious();
    if ($causa !== null) {
        fwrite(STDERR, 'Detalle técnico: ' . $causa::class . "\n");
    }
    exit(1);
}
