<?php

declare(strict_types=1);

namespace McpCorreo\Web;

use McpCorreo\Mcp\RespuestaHttp;

final class Html
{
    public const CSP = "default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'";

    public static function e(?string $texto): string
    {
        return htmlspecialchars((string) $texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** @param list<string> $destinosFormulario orígenes extra a los que un formulario puede terminar redirigiendo */
    public static function pagina(string $titulo, string $cuerpo, int $estado = 200, array $destinosFormulario = []): RespuestaHttp
    {
        $html = '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="robots" content="noindex, nofollow">'
            . '<title>' . self::e($titulo) . '</title><style>'
            . 'body{font-family:system-ui,Arial,sans-serif;background:#EEF2F1;color:#0F2A33;margin:0;padding:24px}'
            . 'main{max-width:860px;margin:0 auto}h1{color:#14505C;font-size:22px}'
            . '.tarjeta{background:#fff;border:1px solid #C9D6D4;border-radius:12px;padding:16px 20px;margin:12px 0}'
            . 'pre{white-space:pre-wrap;background:#E2EAE8;padding:12px;border-radius:8px;font-size:14px}'
            . 'button{border:0;border-radius:8px;padding:8px 16px;font-size:15px;cursor:pointer;margin-right:8px}'
            . '.aprobar{background:#14505C;color:#fff}.rechazar{background:#E2EAE8;color:#0F2A33}'
            . '.muted{color:#3D5961;font-size:14px}input{padding:8px;font-size:15px;margin:4px 0 12px;width:100%;max-width:320px}'
            . 'table{border-collapse:collapse;width:100%;font-size:14px}td,th{border-bottom:1px solid #C9D6D4;padding:6px;text-align:left}'
            . '.aviso{background:#FFE1D9;padding:10px 14px;border-radius:8px}'
            . '</style></head><body><main>' . $cuerpo . '</main></body></html>';

        return new RespuestaHttp($estado, $html, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Content-Security-Policy' => $destinosFormulario === []
                ? self::CSP
                : str_replace("form-action 'self'", "form-action 'self' " . implode(' ', $destinosFormulario), self::CSP),
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
