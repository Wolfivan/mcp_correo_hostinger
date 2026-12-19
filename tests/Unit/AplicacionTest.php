<?php

declare(strict_types=1);

namespace McpCorreo\Tests\Unit;

use McpCorreo\Aplicacion;
use McpCorreo\Buzon\BuzonImap;
use McpCorreo\Buzon\BuzonSimulado;
use McpCorreo\Config;
use PHPUnit\Framework\TestCase;

final class AplicacionTest extends TestCase
{
    private const IMAP = [
        'BUZON_MODO' => 'imap',
        'IMAP_HOST' => 'imap.example.com',
        'IMAP_PUERTO' => '993',
        'IMAP_CIFRADO' => 'ssl',
        'IMAP_CARPETA_BORRADORES' => 'INBOX.Drafts',
        'CORREO_DIRECCION' => 'comercial@example.com',
        'CORREO_CONTRASENA' => 'contrasena-de-prueba',
    ];

    public function testModoSimuladoPorDefecto(): void
    {
        self::assertInstanceOf(BuzonSimulado::class, Aplicacion::buzon(Config::desdeArreglo([])));
    }

    public function testModoImapSeArmaDesdeLaConfiguracionSinConectarse(): void
    {
        self::assertInstanceOf(BuzonImap::class, Aplicacion::buzon(Config::desdeArreglo(self::IMAP)));
    }

    public function testModoImapExigeCadaVariable(): void
    {
        foreach (['IMAP_HOST', 'IMAP_CIFRADO', 'IMAP_CARPETA_BORRADORES', 'CORREO_DIRECCION', 'CORREO_CONTRASENA'] as $clave) {
            $config = self::IMAP;
            unset($config[$clave]);
            try {
                Aplicacion::buzon(Config::desdeArreglo($config));
                self::fail("Debía exigir {$clave}");
            } catch (\RuntimeException $e) {
                self::assertStringContainsString($clave, $e->getMessage());
            }
        }
    }

    public function testCifradoDebeSerSslOTls(): void
    {
        $this->expectException(\RuntimeException::class);
        Aplicacion::buzon(Config::desdeArreglo(['IMAP_CIFRADO' => 'ninguno'] + self::IMAP));
    }

    public function testBuzonInalcanzableNoFiltraDatos(): void
    {
        $config = Config::desdeArreglo(['IMAP_HOST' => '127.0.0.1', 'IMAP_PUERTO' => '1', 'IMAP_TIEMPO_ESPERA' => '2'] + self::IMAP);
        $buzon = Aplicacion::buzon($config);
        try {
            $buzon->listar('INBOX', 5, false);
            self::fail('Debía fallar la conexión');
        } catch (\McpCorreo\Buzon\BuzonNoDisponible $e) {
            self::assertStringNotContainsString('127.0.0.1', $e->getMessage());
            self::assertStringNotContainsString('comercial@', $e->getMessage());
            self::assertStringNotContainsString('contrasena', $e->getMessage());
        }
    }
}
