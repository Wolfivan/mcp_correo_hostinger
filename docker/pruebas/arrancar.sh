#!/bin/sh
# Arranca el conector con secretos aleatorios de un solo uso. El resto de la configuración viene del compose.
set -eu
php -r '
$clave = bin2hex(random_bytes(12));
file_put_contents("/tmp/clave-panel", $clave);
file_put_contents("/tmp/pruebas.env", implode("\n", [
    "MCP_RUTA_SECRETA=" . bin2hex(random_bytes(32)),
    "PANEL_RUTA=" . bin2hex(random_bytes(16)),
    "BAJAS_SECRETO=" . bin2hex(random_bytes(32)),
    "PANEL_CONTRASENA_HASH=\x27" . password_hash($clave, PASSWORD_DEFAULT) . "\x27",
]) . "\n");'
exec php -S 0.0.0.0:8080 -t public public/index.php
