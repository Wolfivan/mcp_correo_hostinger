# MCP correo Hostinger

Servidor [MCP](https://modelcontextprotocol.io) en PHP que permite a Claude trabajar con un buzón de correo
alojado en Hostinger: listar y leer correos, crear borradores y enviar **solo con aprobación humana**.

> Estado: fase 1 (servidor mínimo con buzón simulado). Aún no se conecta a un buzón real.

## Herramientas

| Herramienta | Qué hace |
| --- | --- |
| `listar_correos` | Lista correos de una carpeta (más recientes primero) |
| `leer_correo` | Lee un correo por su `uid`, marcado como contenido externo |

## Probar en local

```bash
composer install
vendor/bin/phpunit
cp .env.example /ruta/fuera/del/repo/.env   # y llena MCP_RUTA_SECRETA (32+ caracteres)
CONECTOR_ENV_PATH=/ruta/fuera/del/repo/.env php -S 127.0.0.1:8080 -t public public/index.php
```

## Seguridad

- Todo valor sensible va en `.env`, nunca en el código. El archivo `.gitignore` lo bloquea.
- Activa el hook antes del primer commit: `git config core.hooksPath scripts/hooks`.
- Reporta vulnerabilidades según [SECURITY.md](SECURITY.md).
