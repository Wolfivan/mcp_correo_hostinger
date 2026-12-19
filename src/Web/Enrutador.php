<?php

declare(strict_types=1);

namespace McpCorreo\Web;

use McpCorreo\Mcp\RespuestaHttp;
use McpCorreo\OAuth\ServidorOAuth;
use McpCorreo\Mcp\TransporteHttp;

/** Reparte cada petición: /baja (pública), /<PANEL_RUTA> (panel) y todo lo demás al servidor MCP. */
final class Enrutador
{
    public function __construct(
        private readonly TransporteHttp $mcp,
        private readonly Panel $panel,
        private readonly PaginaBaja $baja,
        private readonly string $rutaPanel,
        private readonly \Closure $reloj,
        private readonly ?ServidorOAuth $oauth = null,
    ) {
        if (strlen($rutaPanel) < 16 || !preg_match('/^[A-Za-z0-9_-]+$/', $rutaPanel)) {
            throw new \InvalidArgumentException('PANEL_RUTA debe tener al menos 16 letras, números, - o _.');
        }
    }

    /** Solo el panel y la pantalla de autorización usan sesión (cookie); el MCP y la página de baja no. */
    public function usaSesion(string $uri): bool
    {
        $ruta = '/' . trim((string) parse_url($uri, PHP_URL_PATH), '/');
        if ($ruta === '/oauth/autorizar') {
            return $this->oauth !== null;
        }
        $prefijo = '/' . $this->rutaPanel;
        return $ruta === $prefijo || str_starts_with($ruta, $prefijo . '/');
    }

    /**
     * @param array<string, mixed> $post
     * @param array<string, mixed> $sesion
     */
    public function atender(string $metodo, string $uri, string $ip, ?string $origen, string $cuerpo, array $post, array &$sesion, string $autorizacion = ''): RespuestaHttp
    {
        $ruta = '/' . trim((string) parse_url($uri, PHP_URL_PATH), '/');
        $ahora = ($this->reloj)();

        if ($ruta === '/baja') {
            parse_str((string) parse_url($uri, PHP_URL_QUERY), $consulta);
            return $this->baja->atender($metodo, array_filter($consulta, 'is_string'), $ahora);
        }
        if ($this->oauth !== null && $this->oauth->atiende($ruta)) {
            return $this->oauth->atender($metodo, $uri, $cuerpo, $post, $sesion, $ip, $ahora);
        }
        if ($this->usaSesion($uri)) {
            return $this->panel->atender($metodo, substr($ruta, strlen('/' . $this->rutaPanel)) ?: '/', $post, $sesion, $ip, $ahora);
        }
        return $this->mcp->atender($metodo, $uri, $ip, $origen, $cuerpo, $autorizacion);
    }
}
