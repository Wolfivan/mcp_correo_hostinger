<?php

declare(strict_types=1);

namespace McpCorreo\Web;

use McpCorreo\Almacen\Registro;
use McpCorreo\Envios\Bajas;
use McpCorreo\Mcp\RespuestaHttp;

/**
 * Página pública para darse de baja. GET muestra un botón (los antivirus de correo abren enlaces solos,
 * así que un GET no da de baja a nadie); POST confirma, incluido el "un clic" de RFC 8058.
 */
final class PaginaBaja
{
    public function __construct(private readonly Bajas $bajas, private readonly Registro $registro)
    {
    }

    /** @param array<string, string> $consulta parámetros de la URL */
    public function atender(string $metodo, array $consulta, \DateTimeImmutable $ahora): RespuestaHttp
    {
        $c = (string) ($consulta['c'] ?? '');
        $t = (string) ($consulta['t'] ?? '');
        $correo = $this->bajas->verificar($c, $t);
        if ($correo === null) {
            return Html::pagina('Enlace no válido', '<h1>Enlace no válido</h1><p>El enlace está incompleto o fue modificado.</p>', 400);
        }

        if ($metodo === 'POST') {
            $this->bajas->darDeBaja($correo, $ahora);
            $this->registro->anotar('baja', 'destinatario', null, $correo, $ahora);
            return Html::pagina('Listo', '<h1>Listo</h1><p>No volverás a recibir correos de Vitta Minds en ' . Html::e($correo) . '.</p>');
        }
        if ($metodo !== 'GET') {
            return new RespuestaHttp(405, '', ['Allow' => 'GET, POST']);
        }

        $accion = '?c=' . rawurlencode($c) . '&amp;t=' . rawurlencode($t);
        return Html::pagina('Darse de baja', '<h1>Darse de baja</h1><div class="tarjeta">'
            . '<p>¿Quieres dejar de recibir correos de Vitta Minds en <strong>' . Html::e($correo) . '</strong>?</p>'
            . '<form method="post" action="' . $accion . '"><button class="aprobar" type="submit">Sí, darme de baja</button></form></div>');
    }
}
