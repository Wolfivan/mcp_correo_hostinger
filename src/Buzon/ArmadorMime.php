<?php

declare(strict_types=1);

namespace McpCorreo\Buzon;

use McpCorreo\Plantillas\ImagenesIncrustadas;
use PHPMailer\PHPMailer\PHPMailer;

/** Convierte un Borrador en un correo de PHPMailer: MIME para guardar por IMAP o listo para enviar por SMTP. */
final class ArmadorMime
{
    public function __construct(
        private readonly string $remitente,
        private readonly string $nombreRemitente,
        private readonly ?ImagenesIncrustadas $imagenes = null,
    ) {
    }

    /** @param array<string, string> $cabeceras cabeceras adicionales ya validadas (ej. List-Unsubscribe) */
    public function crear(Borrador $borrador, array $cabeceras = []): PHPMailer
    {
        $correo = new PHPMailer(true);
        $correo->CharSet = PHPMailer::CHARSET_UTF8;
        $correo->Encoding = PHPMailer::ENCODING_QUOTED_PRINTABLE;
        $correo->XMailer = ' ';
        $correo->setFrom($this->remitente, $borrador->nombreRemitente ?? $this->nombreRemitente, false);
        foreach ($borrador->para as $destino) {
            $correo->addAddress($destino);
        }
        foreach ($cabeceras as $nombre => $valor) {
            $correo->addCustomHeader($nombre, $valor);
        }
        $correo->Subject = $borrador->asunto;
        $texto = (string) preg_replace('/\r\n|\r|\n/', "\r\n", $borrador->cuerpoTexto);
        if ($borrador->cuerpoHtml !== null) {
            $correo->isHTML(true);
            $correo->Body = $borrador->cuerpoHtml;
            $correo->AltBody = $texto;
            $this->imagenes?->incrustar($correo, $borrador->cuerpoHtml);
        } else {
            $correo->Body = $texto;
        }
        return $correo;
    }

    public function armar(Borrador $borrador): string
    {
        $correo = $this->crear($borrador);
        $correo->preSend();
        return $correo->getSentMIMEMessage();
    }
}
