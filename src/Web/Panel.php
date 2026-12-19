<?php

declare(strict_types=1);

namespace McpCorreo\Web;

use McpCorreo\Almacen\BaseDatos;
use McpCorreo\Almacen\Fecha;
use McpCorreo\Almacen\Registro;
use McpCorreo\Envios\ColaEnvios;
use McpCorreo\Envios\EnvioRechazado;
use McpCorreo\Mcp\RespuestaHttp;

/**
 * Panel de aprobación de envíos. Solo una persona con el usuario y la contraseña del .env puede entrar.
 * Defensas: ruta propia, contraseña con password_hash, bloqueo tras 5 intentos fallidos en 15 minutos,
 * token CSRF en cada formulario, cabeceras de seguridad y vista HTML aislada (CSP sandbox).
 */
final class Panel
{
    private const MAX_INTENTOS = 5;

    public function __construct(
        private readonly ColaEnvios $cola,
        private readonly Registro $registro,
        private readonly BaseDatos $bd,
        private readonly string $base,
        private readonly string $usuario,
        private readonly string $hashContrasena,
    ) {
        if (!str_starts_with($hashContrasena, '$2y$') && !str_starts_with($hashContrasena, '$argon2')) {
            throw new \InvalidArgumentException('PANEL_CONTRASENA_HASH debe ser un hash de password_hash().');
        }
    }

    /**
     * @param array<string, mixed> $post
     * @param array<string, mixed> $sesion se modifica (inicio y cierre de sesión, token CSRF)
     */
    public function atender(string $metodo, string $subruta, array $post, array &$sesion, string $ip, \DateTimeImmutable $ahora): RespuestaHttp
    {
        if (!isset($sesion['csrf']) || !is_string($sesion['csrf'])) {
            $sesion['csrf'] = bin2hex(random_bytes(32));
        }
        $autenticado = ($sesion['panel_usuario'] ?? null) === $this->usuario;

        if ($subruta === '/entrar' && $metodo === 'POST') {
            return $this->entrar($post, $sesion, $ip, $ahora);
        }
        if (!$autenticado) {
            return $this->formularioEntrada($sesion, null);
        }

        if ($metodo === 'POST') {
            if (!is_string($post['csrf'] ?? null) || !hash_equals($sesion['csrf'], $post['csrf'])) {
                return Html::pagina('Sesión vencida', '<p>El formulario venció. Vuelve a cargar la página.</p>', 403);
            }
            return $this->accion($subruta, $post, $sesion, $ahora);
        }

        if (preg_match('~^/ver/(\d+)$~', $subruta, $m)) {
            return $this->verHtml((int) $m[1]);
        }
        return $this->inicio($sesion, $ahora, null);
    }

    private function entrar(array $post, array &$sesion, string $ip, \DateTimeImmutable $ahora): RespuestaHttp
    {
        $st = $this->bd->pdo->prepare('SELECT COUNT(*) FROM intentos_acceso WHERE ip = ? AND fecha > ?');
        $st->execute([$ip, Fecha::utc($ahora->modify('-15 minutes'))]);
        if ((int) $st->fetchColumn() >= self::MAX_INTENTOS) {
            return $this->formularioEntrada($sesion, 'Demasiados intentos. Espera 15 minutos.', 429);
        }

        $usuario = is_string($post['usuario'] ?? null) ? $post['usuario'] : '';
        $contrasena = is_string($post['contrasena'] ?? null) ? $post['contrasena'] : '';
        $csrfOk = is_string($post['csrf'] ?? null) && hash_equals($sesion['csrf'], $post['csrf']);
        $ok = password_verify($contrasena, $this->hashContrasena);   // siempre se calcula, para no revelar tiempos
        if (!$csrfOk || !$ok || !hash_equals($this->usuario, $usuario)) {
            $this->bd->pdo->prepare('INSERT INTO intentos_acceso (ip, fecha) VALUES (?, ?)')->execute([$ip, Fecha::utc($ahora)]);
            $this->registro->anotar('acceso_fallido', 'panel', null, $ip, $ahora);
            return $this->formularioEntrada($sesion, 'Usuario o contraseña incorrectos.', 401);
        }

        $sesion['panel_usuario'] = $this->usuario;
        $sesion['csrf'] = bin2hex(random_bytes(32));
        $sesion['regenerar'] = true;   // index.php regenera el id de sesión
        $this->registro->anotar('acceso', $this->usuario, null, $ip, $ahora);
        return new RespuestaHttp(303, '', ['Location' => $this->base]);
    }

    private function accion(string $subruta, array $post, array &$sesion, \DateTimeImmutable $ahora): RespuestaHttp
    {
        $mensaje = '';
        try {
            switch ($subruta) {
                case '/salir':
                    unset($sesion['panel_usuario']);
                    return new RespuestaHttp(303, '', ['Location' => $this->base]);
                case '/aprobar':
                    $this->cola->aprobar($this->id($post), $this->usuario, $ahora);
                    $mensaje = $this->resumen($this->cola->procesar($ahora));
                    break;
                case '/aprobar-todos':
                    foreach ($this->cola->listar('pendiente', 500) as $envio) {
                        $this->cola->aprobar((int) $envio['id'], $this->usuario, $ahora);
                    }
                    $mensaje = $this->resumen($this->cola->procesar($ahora));
                    break;
                case '/rechazar':
                    $this->cola->rechazar($this->id($post), $this->usuario, $ahora);
                    $mensaje = 'Envío rechazado.';
                    break;
                default:
                    return new RespuestaHttp(404);
            }
        } catch (EnvioRechazado $e) {
            $mensaje = $e->getMessage();
        }
        return $this->inicio($sesion, $ahora, $mensaje);
    }

    private function id(array $post): int
    {
        $id = $post['id'] ?? '';
        if (!is_string($id) || !ctype_digit($id)) {
            throw new EnvioRechazado('Envío no válido.');
        }
        return (int) $id;
    }

    private function resumen(array $r): string
    {
        return "Aprobado. Enviados ahora: {$r['enviados']}. En espera por límite: {$r['en_espera']}."
            . ($r['fallidos'] > 0 ? " Con error: {$r['fallidos']}." : '')
            . ($r['bloqueados'] > 0 ? " Bloqueados por baja: {$r['bloqueados']}." : '');
    }

    private function inicio(array $sesion, \DateTimeImmutable $ahora, ?string $mensaje): RespuestaHttp
    {
        $csrf = Html::e($sesion['csrf']);
        $cupo = $this->cola->cupo($ahora);
        $pendientes = $this->cola->listar('pendiente', 200);

        $h = '<h1>Aprobación de envíos</h1>';
        if ($mensaje !== null) {
            $h .= '<p class="aviso">' . Html::e($mensaje) . '</p>';
        }
        $h .= '<p class="muted">Caben todavía ' . $cupo['hora'] . ' envíos en esta hora y ' . $cupo['dia'] . ' en las últimas 24 horas.</p>';

        if ($pendientes === []) {
            $h .= '<div class="tarjeta">No hay correos pendientes.</div>';
        } else {
            $h .= '<form method="post" action="' . Html::e($this->base) . '/aprobar-todos"><input type="hidden" name="csrf" value="' . $csrf . '">'
                . '<button class="aprobar" type="submit">Aprobar los ' . count($pendientes) . ' pendientes</button></form>';
        }
        foreach ($pendientes as $e) {
            $id = (int) $e['id'];
            $h .= '<div class="tarjeta"><p><strong>#' . $id . ' · Para:</strong> ' . Html::e($e['para'])
                . '<br><strong>Asunto:</strong> ' . Html::e($e['asunto'])
                . ($e['plantilla'] !== null ? '<br><span class="muted">Plantilla: ' . Html::e($e['plantilla'])
                    . ' · <a href="' . Html::e($this->base) . '/ver/' . $id . '" target="_blank" rel="noopener">ver diseño</a></span>' : '')
                . '</p><pre>' . Html::e($e['texto']) . '</pre>'
                . '<form method="post" action="' . Html::e($this->base) . '/aprobar" style="display:inline"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="id" value="' . $id . '"><button class="aprobar" type="submit">Aprobar</button></form>'
                . '<form method="post" action="' . Html::e($this->base) . '/rechazar" style="display:inline"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="id" value="' . $id . '"><button class="rechazar" type="submit">Rechazar</button></form>'
                . '</div>';
        }

        $h .= '<h2>Últimos movimientos</h2><div class="tarjeta"><table><tr><th>Fecha (UTC)</th><th>Acción</th><th>Quién</th><th>Envío</th></tr>';
        foreach ($this->registro->ultimos(15) as $r) {
            $h .= '<tr><td>' . Html::e($r['fecha']) . '</td><td>' . Html::e($r['accion']) . '</td><td>' . Html::e($r['actor'])
                . '</td><td>' . Html::e($r['envio_id'] === null ? '' : '#' . $r['envio_id']) . '</td></tr>';
        }
        $h .= '</table></div><form method="post" action="' . Html::e($this->base) . '/salir"><input type="hidden" name="csrf" value="' . $csrf . '"><button class="rechazar" type="submit">Salir</button></form>';

        return Html::pagina('Aprobación de envíos', $h);
    }

    private function verHtml(int $id): RespuestaHttp
    {
        $envio = $this->cola->obtener($id);
        if ($envio === null || $envio['html'] === null) {
            return new RespuestaHttp(404);
        }
        return new RespuestaHttp(200, (string) $envio['html'], [
            'Content-Type' => 'text/html; charset=utf-8',
            'Content-Security-Policy' => "sandbox; default-src 'none'; style-src 'unsafe-inline'; img-src https: data:",
            'X-Frame-Options' => 'DENY',
        ]);
    }

    private function formularioEntrada(array $sesion, ?string $error, int $estado = 200): RespuestaHttp
    {
        return Html::pagina('Entrar', '<h1>Panel de envíos</h1><div class="tarjeta">'
            . ($error !== null ? '<p class="aviso">' . Html::e($error) . '</p>' : '')
            . '<form method="post" action="' . Html::e($this->base) . '/entrar"><input type="hidden" name="csrf" value="' . Html::e($sesion['csrf']) . '">'
            . '<label>Usuario<br><input name="usuario" autocomplete="username" required></label><br>'
            . '<label>Contraseña<br><input name="contrasena" type="password" autocomplete="current-password" required></label><br>'
            . '<button class="aprobar" type="submit">Entrar</button></form></div>', $estado);
    }
}
