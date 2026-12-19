# MCP correo Hostinger

Servidor [MCP](https://modelcontextprotocol.io) en PHP que permite a Claude trabajar con un buzón de correo
alojado en Hostinger: listar y leer correos, crear borradores y enviar **solo con aprobación humana**.

> Estado: fase 2 (lectura por IMAP y borradores). Ver [docs/fases.md](docs/fases.md).

## Herramientas

| Herramienta | Qué hace |
| --- | --- |
| `listar_correos` | Lista correos de una carpeta (más recientes primero) |
| `leer_correo` | Lee un correo por su `uid`, marcado como contenido externo |
| `crear_borrador` | Guarda un correo en Borradores para revisión humana; no envía |
| `listar_plantillas` | Muestra las plantillas de `plantillas/` y sus variables |
| `solicitar_envio` | Pide enviar un correo (texto libre o plantilla); queda pendiente hasta que una persona lo apruebe |
| `estado_envios` | Estado de las solicitudes y cupo que queda en la hora y en el día |

Claude no puede enviar por su cuenta. Los envíos se aprueban en el panel (`/<PANEL_RUTA>`) y salen respetando
los límites del `.env`; el cron `php scripts/procesar-cola.php /ruta/.env` envía los que quedaron en espera.
Cada correo lleva pie legal y enlace de baja firmado.

## Conectar en claude.ai

En Configuración > Conectores > Agregar conector personalizado, pega `https://<tu-subdominio>/<MCP_RUTA_SECRETA>`.
claude.ai abrirá la pantalla de autorización del conector: entra con `PANEL_USUARIO` y su contraseña. El conector
usa OAuth 2.1 propio (registro dinámico de cliente y PKCE); no hace falta crear ningún cliente a mano.

## Probar en local

```bash
composer install
vendor/bin/phpunit
cp .env.example /ruta/fuera/del/repo/.env   # y llena MCP_RUTA_SECRETA (32+ caracteres)
CONECTOR_ENV_PATH=/ruta/fuera/del/repo/.env php -S 127.0.0.1:8080 -t public public/index.php
```

## Probar con un buzón real

```bash
# BUZON_MODO=imap y los datos IMAP en el .env (fuera del repo)
php scripts/probar-buzon.php /ruta/fuera/del/repo/.env
```

Requiere PHP 8.3+ con `openssl`, `mbstring`, `iconv`, `zip` y `fileinfo`. No necesita la extensión `imap`.

## Seguridad

- Todo valor sensible va en `.env`, nunca en el código. El archivo `.gitignore` lo bloquea.
- Activa el hook antes del primer commit: `git config core.hooksPath scripts/hooks`.
- Reporta vulnerabilidades según [SECURITY.md](SECURITY.md).
