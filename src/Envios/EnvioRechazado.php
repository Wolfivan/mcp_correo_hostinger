<?php

declare(strict_types=1);

namespace McpCorreo\Envios;

/** La solicitud o la aprobación no se puede hacer (ej. destinatario dado de baja, estado incorrecto). */
final class EnvioRechazado extends \RuntimeException
{
}
