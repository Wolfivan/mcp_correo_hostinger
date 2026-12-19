<?php

declare(strict_types=1);

namespace McpCorreo\Buzon;

/** El servidor de correo no respondió o rechazó la conexión. El mensaje nunca incluye credenciales. */
final class BuzonNoDisponible extends \RuntimeException
{
}
