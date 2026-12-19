# 0004 · OAuth propio en el conector

Fecha: 2026-12-19 · Estado: aceptada

## Contexto

Al principio el conector se protegía solo con una ruta secreta y el filtro de IP de Anthropic (160.79.104.0/21).
Ese filtro no distingue cuentas: cualquier usuario de Claude que consiga la URL pasa por las mismas IP. El
repositorio es público, así que todo lo demás del diseño se conoce; solo la URL sería secreta.

## Decisión

- El conector es su propio servidor de autorización OAuth 2.1, dentro de la misma aplicación PHP. No usa un
  proveedor externo (Auth0, Google), para no depender de otra cuenta ni de otro servicio en Hostinger.
- claude.ai se registra solo (registro dinámico, RFC 7591) como cliente público. Solo se aceptan las direcciones de
  regreso de `OAUTH_REDIRECCIONES`: la de claude.ai y las de loopback de Claude Code.
- Para autorizar se entra con el mismo usuario y la misma contraseña del panel, con el mismo bloqueo por intentos.
- PKCE S256 obligatorio, códigos de un uso por 5 minutos, token de acceso de 1 hora, token de renovación de 30 días
  que se cambia en cada uso. Códigos y tokens se guardan solo como hash SHA-256.
- Los metadatos del recurso (RFC 9728) se publican solo bajo la ruta secreta, para no revelarla.
- `MCP_AUTENTICACION=ninguna` existe solo para pruebas locales.

## Consecuencias

- Para usar el conector hace falta la URL secreta, venir de una IP de Anthropic y la contraseña del dueño.
- Claude Code se conecta desde el PC, no desde Anthropic: para usarlo hay que agregar esa IP a `MCP_IPS_PERMITIDAS`.
- Si Hostinger quita la cabecera `Authorization`, el `.htaccess` la pasa a PHP.
