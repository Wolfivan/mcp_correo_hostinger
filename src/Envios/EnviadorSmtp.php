<?php

declare(strict_types=1);

namespace McpCorreo\Envios;

use McpCorreo\Buzon\ArmadorMime;
use McpCorreo\Buzon\Borrador;
use McpCorreo\Config;
use McpCorreo\Plantillas\ImagenesIncrustadas;
use PHPMailer\PHPMailer\PHPMailer;

/** Envío real por el SMTP del dominio. Todos los datos salen del .env. */
final class EnviadorSmtp implements Enviador
{
    /** @param array{host: string, puerto: int, cifrado: string, usuario: string, contrasena: string} $smtp */
    public function __construct(private readonly ArmadorMime $armador, private readonly array $smtp)
    {
    }

    public static function desdeConfig(Config $config): self
    {
        $cifrado = strtolower($config->texto('SMTP_CIFRADO'));
        if (!in_array($cifrado, ['ssl', 'tls'], true)) {
            throw new \RuntimeException('SMTP_CIFRADO debe ser ssl o tls.');
        }
        return new self(
            new ArmadorMime(
                $config->texto('CORREO_DIRECCION'),
                $config->texto('CORREO_NOMBRE_REMITENTE', ''),
                ImagenesIncrustadas::desdeConfig($config),
            ),
            [
                'host' => $config->texto('SMTP_HOST'),
                'puerto' => $config->entero('SMTP_PUERTO', 465),
                'cifrado' => $cifrado === 'ssl' ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS,
                'usuario' => $config->texto('CORREO_DIRECCION'),
                'contrasena' => $config->texto('CORREO_CONTRASENA'),
            ],
        );
    }

    public function enviar(Borrador $borrador, array $cabeceras): void
    {
        $correo = $this->armador->crear($borrador, $cabeceras);
        $correo->isSMTP();
        $correo->Host = $this->smtp['host'];
        $correo->Port = $this->smtp['puerto'];
        $correo->SMTPSecure = $this->smtp['cifrado'];
        $correo->SMTPAuth = true;
        $correo->Username = $this->smtp['usuario'];
        $correo->Password = $this->smtp['contrasena'];
        $correo->Timeout = 20;
        $correo->SMTPDebug = 0;
        try {
            $correo->send();
        } catch (\Throwable $e) {
            throw new \RuntimeException('El servidor SMTP rechazó el envío.', 0, $e);
        }
    }
}
