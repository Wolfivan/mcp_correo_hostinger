<?php

declare(strict_types=1);

namespace McpCorreo;

use McpCorreo\Buzon\BuzonImap;
use McpCorreo\Buzon\BuzonInterface;
use McpCorreo\Buzon\BuzonSimulado;
use McpCorreo\Herramientas\CrearBorrador;
use McpCorreo\Herramientas\LeerCorreo;
use McpCorreo\Herramientas\ListarCorreos;
use McpCorreo\Mcp\Servidor;
use McpCorreo\Mcp\TransporteHttp;
use McpCorreo\Seguridad\FiltroIp;

/** Arma el servidor a partir de la configuración. */
final class Aplicacion
{
    public static function crear(Config $config, ?\Closure $registrarError = null): TransporteHttp
    {
        $buzon = self::buzon($config);
        $servidor = new Servidor(
            [new ListarCorreos($buzon), new LeerCorreo($buzon), new CrearBorrador($buzon)],
            $registrarError,
        );

        return new TransporteHttp(
            $servidor,
            $config->texto('MCP_RUTA_SECRETA'),
            FiltroIp::desdeTexto($config->texto('MCP_IPS_PERMITIDAS')),
        );
    }

    public static function buzon(Config $config): BuzonInterface
    {
        return match ($config->texto('BUZON_MODO', 'simulado')) {
            'simulado' => BuzonSimulado::conEjemplos(),
            'imap' => BuzonImap::desdeConfig($config),
            default => throw new \RuntimeException('BUZON_MODO debe ser simulado o imap.'),
        };
    }
}
