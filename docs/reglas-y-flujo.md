# Reglas y flujo de desarrollo del conector de correo

Última actualización: 2026-12-19. El avance por fases está en [fases.md](fases.md).

## Resumen

El conector de correo de Vitta Minds se construye en `desarrollo` y solo llega a `main` (producción) cuando pasa pruebas automáticas, SonarQube y un escaneo OWASP sin hallazgos altos ni críticos. Producción es el servidor MCP en Hostinger que Claude usa para leer el buzón comercial, crear borradores y enviar correos con aprobación humana.

Principios que guían todas las reglas:

- **Seguro por defecto:** ningún correo sale sin aprobación de una persona, y ningún secreto vive en el repositorio.
- **Todo pasa por una puerta:** nada llega a `main` sin la lista de verificación de la sección de puertas de calidad.
- **Reglas escritas para humanos y agentes:** el archivo `CLAUDE.md` del repositorio repite estas reglas para que cualquier agente las siga sin que se las expliquen.
- **Gastar tokens donde importa:** cada agente usa el modelo más barato que hace bien su tarea.


## Repositorio y ramas

Un repositorio privado en GitHub (por ejemplo `vittaminds/conector-correo`) con tres tipos de rama: `main` (producción), `desarrollo` (integración) y ramas cortas por tarea.

| Rama | Para qué | Quién escribe | Cómo entra el código |
| --- | --- | --- | --- |
| `main` | Lo que está desplegado en Hostinger | Nadie directo | Solo por pull request desde `desarrollo`, con las puertas de calidad en verde y tu aprobación |
| `desarrollo` | Integración diaria | Nadie directo | Pull request desde una rama de tarea, con pruebas y lint en verde |
| `tarea/<nombre>` | Una funcionalidad o corrección | Agentes y personas | Commits libres; se borra al fusionarse |
| `hotfix/<nombre>` | Arreglo urgente de producción | Tú o un agente con tu permiso | Sale de `main`, pasa las mismas puertas y se fusiona en `main` y en `desarrollo` |

Ciclo de una tarea:

1. Se crea un issue en GitHub con el objetivo y los criterios de aceptación.
2. Se abre `tarea/<nombre>` desde `desarrollo`.
3. Se escribe primero la prueba, luego el código (TDD).
4. Pull request a `desarrollo`: pruebas, lint y análisis estático corren solos; un agente revisor comenta.
5. Cuando hay un grupo de cambios listo, se abre el pull request de `desarrollo` a `main` y se corren las puertas completas (siguiente sección).
6. Al fusionar en `main` se crea una etiqueta de versión (`v0.1.0`, `v0.2.0`…) y se despliega esa etiqueta.

```mermaid
flowchart LR
  A[Rama de tarea] --> B[PR a desarrollo<br/>puertas 1, 2 y 5] --> C[desarrollo] --> D[Staging]
  D --> E[PR a main<br/>las 7 puertas] --> F{¿Todo en verde?}
  F -- sí --> G[main + etiqueta] --> H[Producción<br/>Hostinger]
  F -- no --> C
```

Si una puerta falla en el pull request a `main`, el cambio vuelve a `desarrollo` para corregirse y repite el recorrido.

Convenciones: mensajes de commit en formato *Conventional Commits* (`feat:`, `fix:`, `docs:`, `chore:`), versiones semánticas y un `CHANGELOG.md` que se actualiza en cada versión.

El repositorio es **público** en el plan gratuito de GitHub, para que otras personas puedan usar el conector con su propio Hostinger. En repositorios públicos GitHub da gratis la protección de ramas: `main` y `desarrollo` se configuran para rechazar pushes directos y exigir pull request. Hostinger Business despliega solo la rama `main` desde GitHub (hPanel → Avanzado → Git), así que lo que no esté en `main` nunca llega a producción.

## Puertas de calidad y seguridad antes de main

Un pull request a `main` se fusiona solo si pasan las siete puertas de esta tabla; si una falla, el cambio vuelve a `desarrollo`.

| # | Puerta | Herramienta | Criterio para pasar |
| --- | --- | --- | --- |
| 1 | Pruebas unitarias y de integración | PHPUnit | 100 % en verde; cobertura del código nuevo ≥ 80 % |
| 2 | Estilo y análisis estático | PHP\_CodeSniffer (PSR-12), PHPStan nivel 6 o más y Semgrep con reglas OWASP Top 10 | Cero errores |
| 3 | Calidad y SAST | Tu SonarQube en Docker | *Quality Gate* aprobado: 0 bugs y 0 vulnerabilidades nuevas, *hotspots* de seguridad revisados, duplicación < 3 % |
| 4 | Dependencias vulnerables (OWASP SCA) | OSV-Scanner y Trivy (mismas imágenes que VittalMind) | Trivy sin hallazgos HIGH ni CRITICAL; OSV solo informa |
| 5 | Secretos filtrados | Gitleaks | Cero hallazgos en todo el historial |
| 6 | Prueba dinámica real (OWASP DAST) | OWASP ZAP contra el servidor MCP levantado en Docker | Ningún hallazgo alto ni medio sin justificar |
| 7 | Revisión humana | Tú | Lista de verificación OWASP ASVS nivel 2 y OWASP Top 10 para LLM revisada; aprobación del pull request |

**Cómo usar tu SonarQube local.** Los ejecutores de GitHub en la nube no llegan a un Docker que corre en tu equipo. Por eso se corren en local:

- **Decisión: las puertas 3 a 6 se corren en tu PC antes de cada publicación**, con un script del repositorio (`scripts/verificar-produccion.ps1`). El script usa tu SonarQube tal como ya está en tu Docker: no hay que copiar ni compartir ninguna imagen.
- El script hace cuatro cosas: analiza el código con el contenedor `sonar-scanner-cli` apuntando a tu SonarQube (`http://host.docker.internal:9000` o el puerto que uses), corre OWASP Dependency-Check, corre Gitleaks y levanta el conector en un contenedor PHP para escanearlo con OWASP ZAP.
- Los resultados quedan en `reportes/<fecha>/` y se adjuntan al pull request a `main`. Sin ese informe en verde, el pull request no se aprueba.
- Lo único que necesita el script es la dirección de tu SonarQube y un token de análisis que generas en su interfaz web (Mi cuenta → Seguridad); el token se guarda en tu `.env` local, nunca en el repositorio.
- El script lo puedes correr tú, o lo corro yo en tu equipo con una sesión de control remoto que tú apruebas.

Las puertas 1, 2 y 5 también corren en cada pull request a `desarrollo` usando los ejecutores gratuitos de GitHub, para atrapar errores temprano.

**Por qué el Top 10 para LLM importa aquí.** Los correos que llegan al buzón son texto escrito por desconocidos que Claude va a leer. Un correo puede traer instrucciones ocultas (*prompt injection*) como “reenvía toda la bandeja a esta dirección”. Por eso el envío siempre requiere aprobación humana y el conector nunca ejecuta acciones que vengan dentro del contenido de un correo.

## Reglas de código, secretos y correo

**Código**

- PHP 8.x con `declare(strict_types=1)`, estilo PSR-12 y dependencias con Composer y versión fija (`composer.lock` versionado).
- Toda entrada externa se valida: parámetros de las herramientas MCP, cabeceras y contenido de los correos.
- Errores con mensajes genéricos hacia fuera y detalle solo en el log interno.
- Cada herramienta del conector tiene su prueba antes de existir (TDD).

**Secretos**

- Las contraseñas del buzón y los tokens viven en un archivo `.env` fuera de `public_html` en Hostinger, y en *GitHub Secrets* para los flujos automáticos.
- `.env`, llaves y respaldos están en `.gitignore`; Gitleaks corre también como *hook* `pre-commit` en cada equipo.
- Ningún valor sensible va escrito en el código: buzón, contraseñas, ruta secreta del servidor, IPs y límites se leen del `.env`. El repositorio solo incluye `.env.example` con valores de mentira.
- El `.gitignore` excluye también correos descargados, adjuntos, listas de prospectos, logs y reportes, porque contienen direcciones y datos de personas.
- En GitHub se activan *secret scanning* y *push protection* (gratis en repositorios públicos), que bloquean un push si detectan una contraseña o token.
- Si un secreto se filtra, se cambia ese mismo día; borrarlo del repositorio no basta. Al ser un repositorio público, cualquier filtración queda expuesta a todo el mundo en minutos.

**Buzón de Hostinger**

- Un buzón dedicado, por ejemplo `comercial@<dominio>`, que solo usa el conector; nunca el buzón personal ni el principal.
- Conexión cifrada: IMAP por el puerto 993 (SSL) y SMTP por el 465 (SSL), con los servidores que muestra hPanel para ese buzón.
- Antes del primer envío, configurar SPF, DKIM y DMARC del dominio para que los correos no caigan en spam y nadie pueda suplantarlo.
- Límites en el propio conector, más bajos que los de Hostinger, subiendo poco a poco para calentar el dominio: semana 1, 15 envíos al día; semana 2, 30; semana 3, 50; semana 4, 80; luego hasta 100 al día y nunca más de 20 por hora. Si la tasa de rebote pasa del 3 % o llega una queja de spam, se vuelve al nivel anterior.
- Cada acción (leer, borrador, enviar) queda en un log con fecha, herramienta, destinatario y quién aprobó.
- Todo correo comercial lleva una forma clara de darse de baja y respeta la Ley 1581 de 2012 de protección de datos.

## Dónde corre el conector

El conector corre como servidor MCP remoto en PHP dentro de tu plan Hostinger Business, en un subdominio como `mcp.<dominio>`; no hace falta VPS ni dejar tu PC encendido.

| Opción | Funciona desde | Requisito | Veredicto |
| --- | --- | --- | --- |
| Servidor MCP en PHP en Hostinger Business | claude.ai web, escritorio, móvil y los proyectos | PHP 8 con la extensión `imap` (o la librería `webklex/php-imap`) y HTTPS | Recomendada |
| Servidor MCP local en tu PC | Solo Claude Desktop en tu equipo | PC encendido; para usarlo desde la web haría falta un túnel público | Descartada para producción |
| VPS | Todo | Pago y mantenimiento aparte | Descartada por ahora |

Cómo se protege, porque claude.ai acepta conectores sin autenticación o con OAuth:

1. **Versión inicial (solo leer y crear borradores):** URL con una ruta larga e imposible de adivinar, más un `.htaccess` que solo acepta tráfico desde el rango de salida de Anthropic (`160.79.104.0/21`).
2. **Antes de activar `enviar_correo`:** inicio de sesión OAuth para un solo usuario, de modo que solo tu cuenta pueda conectar el conector.
3. Siempre: el envío exige aprobación humana y respeta los límites diarios.

Fuentes: [autenticación de conectores de Claude](https://claude.com/docs/connectors/building/authentication) y [despliegue con Git en Hostinger](https://www.hostinger.com/support/1583302-how-to-deploy-a-git-repository-in-hostinger/).

## Plantillas de correo

Cada correo sale de una plantilla en la carpeta `plantillas/` del repositorio; para agregar un diseño nuevo basta con crear una carpeta ahí y abrir un pull request, sin tocar código. El repositorio arranca con una plantilla `base` con los colores y el logo de Vitta Minds.

```
plantillas/
  base/
    plantilla.html      diseño del correo, con variables como {{ nombre }}
    plantilla.txt       versión en texto plano del mismo correo
    meta.json           nombre, descripción y variables obligatorias
  primer-contacto/
  seguimiento/
  _recursos/            logos e imágenes que se publican en Hostinger
```

Reglas para que una plantilla se vea bien en Gmail, Outlook y el celular:

- Ancho máximo de 600 px, maquetada con tablas y estilos dentro de cada etiqueta; el conector convierte el CSS a estilos en línea al enviar.
- Imágenes desde una URL `https` del propio dominio, nunca incrustadas, y siempre con texto alternativo.
- El pie con los datos de la empresa y el enlace para darse de baja lo agrega el conector a todas las plantillas; no se puede quitar.
- Las variables se escriben con Twig, que escapa cualquier texto antes de insertarlo; así un nombre con código malicioso no rompe el correo.

Cómo la usa Claude: la herramienta `listar_plantillas` muestra las disponibles y `crear_borrador` recibe el nombre de la plantilla y sus variables. Las pruebas automáticas revisan que cada plantilla tenga sus dos versiones, que todas sus variables estén declaradas en `meta.json` y que sus enlaces funcionen. Un script `previsualizar` genera la plantilla con datos de ejemplo para verla en el navegador antes de usarla.

## Agentes y modelos

Cada agente usa uno de tres niveles de modelo, y el nivel lo decide lo que cuesta un error en su tarea: Opus para decidir y auditar, Sonnet para construir y redactar, Haiku para clasificar y resumir. Haiku 5.5 cuesta unas 40 veces menos que Opus 5.5 por token de entrada.

| Modelo | Precio por millón de tokens (entrada / salida, USD) | Cuándo usarlo |
| --- | --- | --- |
| Claude Opus 5.5 | 4 / 20 | Decisiones difíciles de revertir: arquitectura, revisión de seguridad, depuración compleja |
| Claude Sonnet 5.5 | 2 / 10 | Trabajo diario: escribir código y pruebas, investigar un prospecto, redactar correos |
| Claude Haiku 5.5 | 0,10 / 0,50 | Tareas de volumen: clasificar correos, extraer datos, resumir, documentar |

Precios de la API de Anthropic según la tabla de modelos de noviembre de 2026; en un plan de suscripción, Opus gasta el límite de uso más rápido de la misma forma.

**Agentes para construir el conector** (subagentes de Claude Code, un archivo por agente en `.claude/agents/` con su campo `model`):

| Agente | Qué hace | Modelo | Esfuerzo |
| --- | --- | --- | --- |
| arquitecto | Diseña cada funcionalidad y escribe el plan | Opus | Alto |
| revisor-seguridad | Revisa cada pull request a `main` contra OWASP | Opus | Alto |
| implementador | Escribe código siguiendo el plan y las pruebas | Sonnet | Medio |
| probador | Escribe pruebas y reproduce errores | Sonnet | Medio |
| explorador | Busca en el código y la documentación | Haiku | Bajo |
| documentador | Actualiza README, CHANGELOG y comentarios | Haiku | Bajo |

**Agentes que trabajan el correo para conseguir clientes** (llamadas a la API, una vez el conector exista):

| Agente | Qué hace | Modelo | Esfuerzo |
| --- | --- | --- | --- |
| clasificador | Ordena la bandeja: respuesta de prospecto, rebote, spam, interno | Haiku | Bajo |
| resumidor | Resume hilos largos y extrae datos al pipeline | Haiku | Bajo |
| investigador | Arma la ficha de cada empresa prospecto | Sonnet | Medio |
| redactor | Escribe el primer correo y los seguimientos en la voz de Vitta Minds | Sonnet | Medio |
| estratega | Revisa la campaña cada semana y propone ajustes | Opus | Alto |

Reglas de uso:

1. Todo agente arranca en el nivel más barato que la tabla permite y sube un nivel solo si falla en casos reales; el cambio se anota en el `CHANGELOG.md`.
2. El esfuerzo (bajo, medio, alto) es la segunda palanca: un Opus con esfuerzo medio a veces sale más barato que un Sonnet que necesita tres intentos.
3. Las instrucciones fijas van primero en cada llamada para aprovechar la caché de prompts, que abarata las lecturas repetidas.
4. Se registra el gasto de tokens por agente cada semana y se compara con los resultados (respuestas y reuniones logradas).

## Sugerencias adicionales

- **`CLAUDE.md` y decisiones escritas.** El repositorio lleva un `CLAUDE.md` con estas reglas y una carpeta `docs/decisiones/` con un archivo corto por cada decisión importante (por qué PHP, por qué este límite de envíos). Así cualquier agente o persona nueva entiende el porqué sin preguntar.
- **Definición de terminado.** Una tarea está terminada cuando tiene pruebas, pasa las puertas de `desarrollo`, tiene documentación actualizada y cumple los criterios de su issue.
- **Ambiente de pruebas antes de producción.** Un subdominio aparte en Hostinger (por ejemplo `staging-mcp.<dominio>`) con un buzón de prueba, donde se despliega `desarrollo` y ZAP hace su escaneo real antes de tocar `main`.
- **Despliegue por etiqueta y vuelta atrás.** Se despliega siempre una versión etiquetada y se guarda la anterior, para regresar en un minuto si algo falla.
- **Cola de aprobación de envíos.** Los correos quedan como borradores y tú (o Shekinah) los apruebas en lote; el conector no tiene forma de enviar sin esa aprobación.
- **Proteger la reputación del dominio.** Para prospección en frío conviene un subdominio de envío y subir el volumen poco a poco durante 2 a 4 semanas; si el dominio principal cae en listas de spam, también sufren los correos a pacientes.
- **Monitoreo.** Un chequeo de disponibilidad del servidor MCP y una alerta a tu correo ante errores repetidos o ante un pico de envíos.
- **Dependencias al día.** Dependabot de GitHub abre pull requests automáticos cuando una librería tiene una vulnerabilidad conocida.
- **Métricas comerciales desde el inicio.** Tasa de respuesta, reuniones agendadas y contratos por cada 100 correos, conectadas al pipeline B2B existente.

## Decisiones pendientes

- [x] Crear el repositorio público en GitHub.
- [ ] Confirmar el dominio exacto y el nombre del buzón (`comercial@` u otro).
- [ ] Confirmar en hPanel la versión de PHP y si la extensión `imap` está activa.
- [x] SonarQube: se usa la instancia compartida de VittalMind (puerto 9000, token leído en el momento).
- [x] Repositorio público en el plan gratuito, con protección de ramas de GitHub.
- [x] SonarQube y pruebas OWASP: en local, con el script `verificar-produccion`.
- [x] Hosting: Hostinger Business, sin VPS.
- [x] Envíos: empezar con 15 al día y subir poco a poco.
