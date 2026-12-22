# Fases del proyecto

Registro del avance del conector. Se actualiza al cerrar cada fase o cuando cambia su estado.
Reglas de trabajo: [reglas-y-flujo.md](reglas-y-flujo.md).

**Fase actual: 2 · Buzón real** (código terminado y en `main`; falta probarlo con el buzón de Hostinger).

```mermaid
flowchart TD
  F0["Fase 0 · Reglas ✅"] --> F1["Fase 1 · Servidor MCP mínimo ✅"]
  F1 --> F2["Fase 2 · Buzón real 🔵 aquí"] --> F3["Fase 3 · Despliegue y conexión"]
  F3 --> F4["Fase 4 · Envío seguro"] --> F5["Fase 5 · Versión 1.0"] --> F6["Fase 6 · Prospección"]
```

| Fase | Qué se entrega | Estado | Qué se necesita para empezarla |
| --- | --- | --- | --- |
| 0. Reglas | Reglas de trabajo, `.gitignore`, `.env.example`, Gitleaks, script de verificación | ✅ Terminada | Nada |
| 1. Servidor MCP mínimo | Protocolo MCP en PHP, `listar_correos` y `leer_correo` con buzón simulado, pruebas | ✅ Terminada | Nada |
| 2. Buzón real | Lectura por IMAP y borradores en el buzón de Hostinger | 🔵 En curso | Dominio y buzón creados; PHP con extensión `imap`; GitHub conectado |
| 3. Despliegue y conexión | Subdominio con SSL, ruta secreta, filtro de IP, conector agregado en claude.ai | ⏳ Pendiente | Subdominio creado; Git de hPanel enlazado a `main` |
| 4. Envío seguro | Envío con aprobación humana, plantillas, límites diarios, bajas, registro, OAuth | ✅ Terminada en código | SPF, DKIM y DMARC configurados antes de enviar de verdad |
| 5. Versión 1.0 | Las 7 puertas en verde, escaneo OWASP ZAP, etiqueta `v1.0.0` en `main` | 🔵 En curso | Etiqueta `v1.0.0` después de probar en Hostinger (fase 3) |
| 6. Prospección | Agentes clasificador, investigador y redactor; calentamiento del dominio | ⏳ Pendiente | Lista inicial de empresas y plantilla de primer contacto aprobada |

## Detalle por fase

### Fase 0 · Reglas ✅
- [x] Reglas de ramas, puertas de calidad y modelos por agente ([reglas-y-flujo.md](reglas-y-flujo.md))
- [x] `.gitignore` para repositorio público y `.env.example` con valores de mentira
- [x] Gitleaks (`.gitleaks.toml`) y hook `scripts/hooks/pre-commit`, probado: bloquea contraseñas y archivos `.env`
- [x] `SECURITY.md`, `CLAUDE.md`, decisión [0001](decisiones/0001-mcp-en-php-sobre-hostinger.md)
- [x] `scripts/verificar-produccion.ps1` y `sonar-project.properties` (SonarQube compartido de VittalMind)
- [x] Primera corrida real del script en el PC de desarrollo (2026-12-21)

### Fase 1 · Servidor MCP mínimo ✅
- [x] Núcleo JSON-RPC / MCP: `initialize`, `ping`, `tools/list`, `tools/call`, notificaciones
- [x] Transporte HTTP: ruta secreta, filtro de IP de Anthropic, validación de origen, límite de tamaño
- [x] Herramientas `listar_correos` y `leer_correo` con validación de argumentos
- [x] Aviso de "contenido externo" en cada correo leído (defensa contra prompt injection)
- [x] Buzón simulado para desarrollo y pruebas
- [x] 31 pruebas unitarias en verde; prueba de extremo a extremo con servidor PHP local
- [x] CI de GitHub Actions (pruebas + Gitleaks) y Dependabot
- [x] Subir `desarrollo` y `main` a GitHub (2026-12-22)
- [ ] Definir licencia del repositorio

### Fase 2 · Buzón real 🔵
- [x] `BuzonImap` con `webklex/php-imap`: funciona aunque Hostinger no tenga la extensión `imap` de PHP ([decisión 0002](decisiones/0002-imap-con-webklex.md))
- [x] Todos los datos de conexión salen del `.env` (`IMAP_HOST`, `IMAP_PUERTO`, `IMAP_CIFRADO`, `IMAP_CARPETA_BORRADORES`, `CORREO_DIRECCION`, `CORREO_CONTRASENA`); nada queda escrito en el código
- [x] Herramienta `crear_borrador`: guarda en Borradores con PHPMailer, valida destinatarios y bloquea la inyección de cabeceras; nunca envía
- [x] Los errores del buzón llegan a Claude como "el buzón no respondió", sin servidor, usuario ni contraseña
- [x] 51 pruebas unitarias en verde y 2 de integración contra un servidor IMAP de prueba (pymap): listar, leer y guardar borrador
- [x] `scripts/probar-buzon.php` para probar la conexión con el `.env` real
- [ ] Llenar el `.env` con los datos del buzón de Hostinger
- [ ] Correr `php scripts/probar-buzon.php <ruta-al-.env>` y anotar la carpeta de borradores real
- [ ] Confirmar en hPanel PHP 8.3 o superior con las extensiones `openssl`, `mbstring`, `iconv`, `zip` y `fileinfo`

### Fase 4 · Envío seguro ✅
- [x] Claude no tiene herramienta para enviar directo: `solicitar_envio` deja el correo **pendiente** y solo una persona lo aprueba ([decisión 0003](decisiones/0003-envio-con-aprobacion.md))
- [x] Panel de aprobación en una ruta secreta (`PANEL_RUTA`): usuario y hash de contraseña del `.env`, bloqueo tras 5 intentos fallidos en 15 minutos, token CSRF, cookie `Secure`/`HttpOnly`/`SameSite=Strict`, vista del diseño aislada con CSP `sandbox`
- [x] Cola en SQLite (`DATOS_RUTA`, fuera de `public_html`) con límites por hora y por 24 horas (`LIMITE_ENVIOS_HORA`, `LIMITE_ENVIOS_DIA`); lo que no cabe espera su turno
- [x] Envío por SMTP de Hostinger (`ENVIO_MODO=smtp`); `simulado` para pruebas. Tres fallos seguidos lo marcan `fallido`
- [x] Plantillas Twig en `plantillas/<nombre>/` con plantilla `base` de marca; variables escapadas y validadas contra `meta.json`; herramienta `listar_plantillas`
- [x] Bajas: enlace firmado con HMAC (`BAJAS_SECRETO`) y pie legal en cada correo, cabeceras `List-Unsubscribe` de un clic (RFC 8058); quien se da de baja no vuelve a recibir, ni aunque ya estuviera aprobado
- [x] Registro de cada paso (solicitud, aprobación, envío, error, baja, accesos al panel) y herramienta `estado_envios`
- [x] `scripts/procesar-cola.php` para el cron de Hostinger
- [x] 102 pruebas unitarias en verde y prueba de punta a punta con `php -S` (solicitar → entrar al panel → aprobar → enviar dentro del límite → baja)
- [x] OAuth 2.1 para el conector ([decisión 0004](decisiones/0004-oauth-propio.md)): al conectar, claude.ai abre una pantalla del subdominio donde entras con el usuario del panel; registro dinámico de cliente, PKCE S256, códigos de un uso, tokens guardados como hash, renovación con rotación
- [x] El endpoint MCP exige token además de la ruta secreta y el filtro de IP; los metadatos del recurso solo se publican bajo la ruta secreta
- [x] 118 pruebas unitarias en verde y flujo OAuth de punta a punta con `php -S`
- [ ] SPF, DKIM y DMARC del dominio antes de pasar a `ENVIO_MODO=smtp`
- [ ] Generar el hash del panel y los secretos en el `.env` de producción
- [ ] Probar la conexión real desde claude.ai (fase 3)

### Fase 5 · Versión 1.0 🔵
- [x] Imagen de pruebas con cobertura (`docker/pruebas/Dockerfile`)
- [x] Escaneo activo de OWASP ZAP contra un conector desechable (`docker-compose.pruebas.yml`), con sesión del panel y token MCP
- [x] Corregido lo que encontró ZAP: con peticiones simultáneas la base se bloqueaba, no se contaban algunos intentos fallidos de entrada y el error mostraba detalles internos
- [x] Todas las respuestas llevan CSP y `X-Frame-Options`; ya no se anuncia la versión de PHP
- [x] `scripts/verificar-produccion.ps1` corre completo en PowerShell 5.1
- [x] PSR-12 (PHP_CodeSniffer) y PHPStan nivel 6 en el script, en verde
- [ ] Etiqueta `v1.0.0`

## Bitácora

| Fecha | Cambio |
| --- | --- |
| 2026-12-22 | Todas las puertas en verde; primera publicación de `desarrollo` y `main` en GitHub. |
| 2026-12-21 | Primera corrida completa de las puertas en el PC, con SonarQube y ZAP activo. Se arregló el script y se agregó el entorno de pruebas. |
| 2026-12-21 | Plantillas de marca con imágenes incrustadas, plantilla `invitacion-app` y nombre del remitente en `solicitar_envio`. |
| 2026-12-19 | Fase 4 terminada en código: OAuth 2.1 propio (registro dinámico, PKCE, rotación de tokens); 118 pruebas en verde. Falta probarla en Hostinger. |
| 2026-12-19 | Fase 4 (parte 1): cola con aprobación, panel, límites, plantillas, bajas y registro; 102 pruebas en verde. Falta OAuth. |
| 2026-12-19 | Fase 2: lectura IMAP, `crear_borrador` y script de prueba; probado contra servidor IMAP de prueba. Falta el buzón real. |
| 2026-12-19 | Fase 0 terminada. Fase 1 terminada en local: commit inicial en `desarrollo`, 31 pruebas en verde. |
