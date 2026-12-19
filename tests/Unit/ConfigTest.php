<?php

declare(strict_types=1);

namespace McpCorreo\Tests\Unit;

use McpCorreo\Config;
use PHPUnit\Framework\TestCase;

final class ConfigTest extends TestCase
{
    public function testLeeArchivoEnv(): void
    {
        $ruta = tempnam(sys_get_temp_dir(), 'env');
        file_put_contents($ruta, "# comentario\nCORREO_NOMBRE_REMITENTE=\"Vitta Minds\"\nLIMITE_ENVIOS_DIA=15 # inicio\nclave_minuscula=x\n");
        try {
            $config = Config::desdeArchivo($ruta);
            self::assertSame('Vitta Minds', $config->texto('CORREO_NOMBRE_REMITENTE'));
            self::assertSame(15, $config->entero('LIMITE_ENVIOS_DIA', 0));
            self::assertSame('defecto', $config->texto('NO_EXISTE_ZZ', 'defecto'));
        } finally {
            unlink($ruta);
        }
    }

    public function testFaltaVariableObligatoria(): void
    {
        $this->expectException(\RuntimeException::class);
        Config::desdeArreglo([])->texto('NO_EXISTE_ZZ');
    }

    public function testArchivoInexistenteNoRevelaLaRuta(): void
    {
        try {
            Config::desdeArchivo('/ruta/secreta/.env');
            self::fail('Debía lanzar excepción');
        } catch (\RuntimeException $e) {
            self::assertStringNotContainsString('/ruta/secreta', $e->getMessage());
        }
    }
}
