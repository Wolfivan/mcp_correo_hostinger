<?php

declare(strict_types=1);

namespace McpCorreo\Mcp;

use McpCorreo\Seguridad\FiltroIp;

/**
 * Transporte "Streamable HTTP" de MCP, en su forma más simple: cada POST trae
 * un mensaje JSON-RPC y recibe una respuesta JSON. No abre flujos SSE (GET → 405).
 * Antes de tocar el protocolo aplica las defensas: ruta secreta, filtro de IP,
 * origen, token OAuth y tamaño máximo.
 */
final class TransporteHttp
{
    private const TAMANO_MAXIMO = 1_048_576;
    private const ORIGENES_PERMITIDOS = ['https://claude.ai', 'https://claude.com'];

    public function __construct(
        private readonly Servidor $servidor,
        private readonly string $rutaSecreta,
        private readonly FiltroIp $filtroIp,
        /** fn(string $cabeceraAuthorization): ?RespuestaHttp — null si el token sirve; sin él no se pide token */
        private readonly ?\Closure $exigirToken = null,
    ) {
        if (strlen($rutaSecreta) < 32) {
            throw new \InvalidArgumentException('MCP_RUTA_SECRETA debe tener al menos 32 caracteres.');
        }
    }

    public function atender(string $metodo, string $ruta, string $ipCliente, ?string $origen, string $cuerpo, string $autorizacion = ''): RespuestaHttp
    {
        // La ruta va primero y responde 404 igual que cualquier página inexistente.
        $ruta = '/' . trim((string) parse_url($ruta, PHP_URL_PATH), '/');
        if (!hash_equals('/' . $this->rutaSecreta, $ruta)) {
            return new RespuestaHttp(404);
        }
        if (!$this->filtroIp->permite($ipCliente)) {
            return new RespuestaHttp(403);
        }
        if ($origen !== null && $origen !== '' && !in_array($origen, self::ORIGENES_PERMITIDOS, true)) {
            return new RespuestaHttp(403);
        }
        if ($this->exigirToken !== null && ($sinPermiso = ($this->exigirToken)($autorizacion)) !== null) {
            return $sinPermiso;
        }
        if ($metodo !== 'POST') {
            return new RespuestaHttp(405, '', ['Allow' => 'POST']);
        }
        if (strlen($cuerpo) > self::TAMANO_MAXIMO) {
            return new RespuestaHttp(413);
        }

        $respuesta = $this->servidor->manejar($cuerpo);
        if ($respuesta === null) {
            return new RespuestaHttp(202);
        }

        return new RespuestaHttp(
            200,
            json_encode($respuesta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            ['Content-Type' => 'application/json; charset=utf-8']
        );
    }
}
