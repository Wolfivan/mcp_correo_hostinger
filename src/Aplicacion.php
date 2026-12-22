<?php

declare(strict_types=1);

namespace McpCorreo;

use McpCorreo\Almacen\BaseDatos;
use McpCorreo\Almacen\Registro;
use McpCorreo\Buzon\BuzonImap;
use McpCorreo\Buzon\BuzonInterface;
use McpCorreo\Buzon\BuzonSimulado;
use McpCorreo\Envios\Bajas;
use McpCorreo\Envios\ColaEnvios;
use McpCorreo\Envios\EnviadorSimulado;
use McpCorreo\Envios\EnviadorSmtp;
use McpCorreo\Envios\Enviador;
use McpCorreo\Herramientas\CrearBorrador;
use McpCorreo\Herramientas\EstadoEnvios;
use McpCorreo\Herramientas\LeerCorreo;
use McpCorreo\Herramientas\ListarCorreos;
use McpCorreo\Herramientas\ListarPlantillas;
use McpCorreo\Herramientas\SolicitarEnvio;
use McpCorreo\Mcp\Servidor;
use McpCorreo\Mcp\TransporteHttp;
use McpCorreo\Plantillas\ImagenesIncrustadas;
use McpCorreo\Plantillas\Plantillas;
use McpCorreo\OAuth\ServidorOAuth;
use McpCorreo\Seguridad\Acceso;
use McpCorreo\Seguridad\FiltroIp;
use McpCorreo\Web\Enrutador;
use McpCorreo\Web\PaginaBaja;
use McpCorreo\Web\Panel;

/** Arma toda la aplicación a partir de la configuración. Ningún valor sensible está en el código. */
final class Aplicacion
{
    public static function crear(Config $config, ?\Closure $registrarError = null, ?BaseDatos $bd = null, ?Enviador $enviador = null): Enrutador
    {
        $reloj = static fn (): \DateTimeImmutable => new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $bd ??= BaseDatos::abrir($config->texto('DATOS_RUTA'));
        $registro = new Registro($bd);
        $bajas = new Bajas($bd, $config->texto('BAJAS_SECRETO'), rtrim($config->texto('URL_PUBLICA'), '/') . '/baja');
        $cola = self::cola($config, $bd, $registro, $bajas, $enviador);
        $plantillas = new Plantillas(self::rutaPlantillas($config));
        $buzon = self::buzon($config);

        $servidor = new Servidor([
            new ListarCorreos($buzon),
            new LeerCorreo($buzon),
            new CrearBorrador($buzon),
            new ListarPlantillas($plantillas),
            new SolicitarEnvio($cola, $plantillas, $reloj),
            new EstadoEnvios($cola, $reloj),
        ], $registrarError);

        $acceso = new Acceso($bd, $registro, $config->texto('PANEL_USUARIO'), $config->texto('PANEL_CONTRASENA_HASH'));
        $rutaMcp = $config->texto('MCP_RUTA_SECRETA');
        $oauth = match ($config->texto('MCP_AUTENTICACION', 'oauth')) {
            'oauth' => new ServidorOAuth($bd, $registro, $acceso, $config->texto('URL_PUBLICA'), $rutaMcp, self::lista(
                $config->texto('OAUTH_REDIRECCIONES', 'https://claude.ai/api/mcp/auth_callback,http://localhost/callback,http://127.0.0.1/callback')
            )),
            'ninguna' => null,
            default => throw new \RuntimeException('MCP_AUTENTICACION debe ser oauth o ninguna.'),
        };
        $exigirToken = $oauth === null ? null : static fn (string $autorizacion) => $oauth->exigirToken($autorizacion, $reloj());

        $mcp = new TransporteHttp($servidor, $rutaMcp, FiltroIp::desdeTexto($config->texto('MCP_IPS_PERMITIDAS')), $exigirToken);
        $panel = new Panel($cola, $registro, $acceso, '/' . $config->texto('PANEL_RUTA'), ImagenesIncrustadas::desdeConfig($config));

        return new Enrutador($mcp, $panel, new PaginaBaja($bajas, $registro), $config->texto('PANEL_RUTA'), $reloj, $oauth, $registrarError);
    }

    public static function cola(Config $config, BaseDatos $bd, Registro $registro, Bajas $bajas, ?Enviador $enviador = null): ColaEnvios
    {
        $enviador ??= match ($config->texto('ENVIO_MODO', 'simulado')) {
            'simulado' => new EnviadorSimulado(),
            'smtp' => EnviadorSmtp::desdeConfig($config),
            default => throw new \RuntimeException('ENVIO_MODO debe ser simulado o smtp.'),
        };
        return new ColaEnvios(
            $bd,
            $registro,
            $bajas,
            $enviador,
            $config->entero('LIMITE_ENVIOS_HORA', 20),
            $config->entero('LIMITE_ENVIOS_DIA', 15),
            $config->texto('EMPRESA_PIE', 'Vitta Minds S.A.S. · Chía, Cundinamarca, Colombia'),
        );
    }

    public static function rutaPlantillas(Config $config): string
    {
        return $config->texto('PLANTILLAS_RUTA', dirname(__DIR__) . '/plantillas');
    }

    /** @return list<string> */
    private static function lista(string $texto): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $texto)), static fn (string $v): bool => $v !== ''));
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
