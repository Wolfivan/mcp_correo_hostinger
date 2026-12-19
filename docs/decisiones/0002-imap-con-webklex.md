# 0002 · IMAP con webklex/php-imap y armado de correos con PHPMailer

Fecha: 2026-12-19 · Estado: aceptada

## Contexto
La extensión `imap` de PHP salió del núcleo en PHP 8.4 y no siempre está disponible en hosting compartido.

## Decisión
- Lectura y borradores con `webklex/php-imap` (MIT), que habla IMAP por sockets sin la extensión.
- Los mensajes MIME se arman con `phpmailer/phpmailer`, que también se usará para enviar por SMTP en la fase 4.
- Solo se aceptan conexiones cifradas (`IMAP_CIFRADO` = `ssl` o `tls`) con validación de certificado.

## Consecuencias
- Requiere PHP 8.3+ (dependencias de webklex) con `openssl`, `mbstring`, `iconv`, `zip` y `fileinfo`.
- Más dependencias en `vendor/`; Dependabot y Trivy/OSV las vigilan.
