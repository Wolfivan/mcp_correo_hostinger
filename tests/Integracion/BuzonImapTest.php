<?php

declare(strict_types=1);

namespace McpCorreo\Tests\Integracion;

use McpCorreo\Buzon\ArmadorMime;
use McpCorreo\Buzon\Borrador;
use McpCorreo\Buzon\BuzonImap;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Pruebas contra un servidor IMAP de prueba (nunca el buzón comercial). En pymap no hay carpeta Drafts, así que usa INBOX.
 * Se activan con IMAP_PRUEBA_HOST, por ejemplo con pymap en local:
 *   pymap --port 1143 --cert c.pem --key k.pem dict --demo-data
 *   IMAP_PRUEBA_HOST=127.0.0.1 IMAP_PRUEBA_PUERTO=1143 vendor/bin/phpunit --group integracion
 */
#[Group('integracion')]
final class BuzonImapTest extends TestCase
{
    private BuzonImap $buzon;

    protected function setUp(): void
    {
        $host = getenv('IMAP_PRUEBA_HOST');
        if ($host === false || $host === '') {
            self::markTestSkipped('Sin servidor IMAP de prueba (IMAP_PRUEBA_HOST).');
        }
        $this->buzon = new BuzonImap(
            [
                'host' => $host,
                'port' => (int) (getenv('IMAP_PRUEBA_PUERTO') ?: 1143),
                'encryption' => 'starttls',
                'validate_cert' => false, // certificado autofirmado del servidor de prueba
                'username' => getenv('IMAP_PRUEBA_USUARIO') ?: 'demouser',
                'password' => getenv('IMAP_PRUEBA_CONTRASENA') ?: 'demopass',
                'protocol' => 'imap',
                'timeout' => 10,
            ],
            getenv('IMAP_PRUEBA_BORRADORES') ?: 'INBOX',
            new ArmadorMime('comercial@example.com', 'Prueba'),
        );
    }

    public function testListaYLeeCorreos(): void
    {
        $correos = $this->buzon->listar('INBOX', 3, false);
        self::assertNotEmpty($correos);
        self::assertLessThanOrEqual(3, count($correos));

        $leido = $this->buzon->leer('INBOX', $correos[0]->uid);
        self::assertNotNull($leido);
        self::assertSame($correos[0]->uid, $leido->uid);
    }

    public function testGuardaBorradorEnLaCarpetaConfigurada(): void
    {
        $asunto = 'Borrador de prueba ' . bin2hex(random_bytes(4));
        $this->buzon->guardarBorrador(new Borrador(['sst@example.com'], $asunto, 'Cuerpo'));

        $asuntos = array_map(static fn ($c) => $c->asunto, $this->buzon->listar(getenv('IMAP_PRUEBA_BORRADORES') ?: 'INBOX', 50, false));
        self::assertContains($asunto, $asuntos);
    }
}
