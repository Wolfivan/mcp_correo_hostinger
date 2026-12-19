<?php

declare(strict_types=1);

namespace McpCorreo\Buzon;

use PHPMailer\PHPMailer\PHPMailer;

/** Convierte un Borrador en un mensaje MIME listo para guardar por IMAP (y, en la fase 4, enviar por SMTP). */
final class ArmadorMime
{
    public function __construct(
        private readonly string $remitente,
        private readonly string $nombreRemitente,
    ) {
    }

    public function armar(Borrador $borrador): string
    {
        $correo = new PHPMailer(true);
        $correo->CharSet = PHPMailer::CHARSET_UTF8;
        $correo->Encoding = PHPMailer::ENCODING_QUOTED_PRINTABLE;
        $correo->XMailer = ' ';
        $correo->setFrom($this->remitente, $this->nombreRemitente, false);
        foreach ($borrador->para as $destino) {
            $correo->addAddress($destino);
        }
        $correo->Subject = $borrador->asunto;
        $texto = (string) preg_replace('/\r\n|\r|\n/', "\r\n", $borrador->cuerpoTexto);
        if ($borrador->cuerpoHtml !== null) {
            $correo->isHTML(true);
            $correo->Body = $borrador->cuerpoHtml;
            $correo->AltBody = $texto;
        } else {
            $correo->Body = $texto;
        }
        $correo->preSend();

        return $correo->getSentMIMEMessage();
    }
}
