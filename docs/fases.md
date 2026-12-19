# Fases del proyecto

Registro del avance del conector. Se actualiza al cerrar cada fase o cuando cambia su estado.
Reglas de trabajo: [reglas-y-flujo.md](reglas-y-flujo.md).

**Fase actual: 1 · Servidor MCP mínimo** (terminada en local; falta subirla a GitHub).

```mermaid
flowchart TD
  F0["Fase 0 · Reglas ✅"] --> F1["Fase 1 · Servidor MCP mínimo 🔵 aquí"]
  F1 --> F2["Fase 2 · Buzón real"] --> F3["Fase 3 · Despliegue y conexión"]
  F3 --> F4["Fase 4 · Envío seguro"] --> F5["Fase 5 · Versión 1.0"] --> F6["Fase 6 · Prospección"]
```

| Fase | Qué se entrega | Estado | Qué se necesita para empezarla |
| --- | --- | --- | --- |
| 0. Reglas | Reglas de trabajo, `.gitignore`, `.env.example`, Gitleaks, script de verificación | ✅ Terminada | Nada |
| 1. Servidor MCP mínimo | Protocolo MCP en PHP, `listar_correos` y `leer_correo` con buzón simulado, pruebas | 🔵 Terminada en local, pendiente de subir | Nada |
| 2. Buzón real | Lectura por IMAP y borradores en el buzón de Hostinger | ⏳ Pendiente | Dominio y buzón creados; PHP con extensión `imap`; GitHub conectado |
| 3. Despliegue y conexión | Subdominio con SSL, ruta secreta, filtro de IP, conector agregado en claude.ai | ⏳ Pendiente | Subdominio creado; Git de hPanel enlazado a `main` |
| 4. Envío seguro | `enviar_correo` con aprobación, plantillas, límites diarios, logs, OAuth | ⏳ Pendiente | SPF, DKIM y DMARC configurados |
| 5. Versión 1.0 | Las 7 puertas en verde, escaneo OWASP ZAP, etiqueta `v1.0.0` en `main` | ⏳ Pendiente | Correr `scripts/verificar-produccion.ps1` en el PC de desarrollo |
| 6. Prospección | Agentes clasificador, investigador y redactor; calentamiento del dominio | ⏳ Pendiente | Lista inicial de empresas y plantilla de primer contacto aprobada |

## Detalle por fase

### Fase 0 · Reglas ✅
- [x] Reglas de ramas, puertas de calidad y modelos por agente ([reglas-y-flujo.md](reglas-y-flujo.md))
- [x] `.gitignore` para repositorio público y `.env.example` con valores de mentira
- [x] Gitleaks (`.gitleaks.toml`) y hook `scripts/hooks/pre-commit`, probado: bloquea contraseñas y archivos `.env`
- [x] `SECURITY.md`, `CLAUDE.md`, decisión [0001](decisiones/0001-mcp-en-php-sobre-hostinger.md)
- [x] `scripts/verificar-produccion.ps1` y `sonar-project.properties` (SonarQube compartido de VittalMind)
- [ ] Primera corrida real del script en el PC de desarrollo

### Fase 1 · Servidor MCP mínimo 🔵
- [x] Núcleo JSON-RPC / MCP: `initialize`, `ping`, `tools/list`, `tools/call`, notificaciones
- [x] Transporte HTTP: ruta secreta, filtro de IP de Anthropic, validación de origen, límite de tamaño
- [x] Herramientas `listar_correos` y `leer_correo` con validación de argumentos
- [x] Aviso de "contenido externo" en cada correo leído (defensa contra prompt injection)
- [x] Buzón simulado para desarrollo y pruebas
- [x] 31 pruebas unitarias en verde; prueba de extremo a extremo con servidor PHP local
- [x] CI de GitHub Actions (pruebas + Gitleaks) y Dependabot
- [ ] Subir la rama `desarrollo` a GitHub
- [ ] Definir licencia del repositorio

### Fase 2 · Buzón real
- [ ] `BuzonImap` que implementa `BuzonInterface` (lectura, carpetas, no leídos)
- [ ] `crear_borrador` guardando en la carpeta Borradores
- [ ] Pruebas contra un buzón de prueba, nunca el comercial

## Bitácora

| Fecha | Cambio |
| --- | --- |
| 2026-12-19 | Fase 0 terminada. Fase 1 terminada en local: commit inicial en `desarrollo`, 31 pruebas en verde. |
