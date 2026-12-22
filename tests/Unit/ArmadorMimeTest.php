<?php

declare(strict_types=1);

namespace McpCorreo\Tests\Unit;

use McpCorreo\Buzon\ArmadorMime;
use McpCorreo\Buzon\Borrador;
use PHPUnit\Framework\TestCase;

final class ArmadorMimeTest extends TestCase
{
    public function testArmaUnMensajeConRemitenteDestinoYAsuntoEnUtf8(): void
    {
        $mime = (new ArmadorMime('comercial@example.com', 'Vitta Minds'))->armar(
            new Borrador(['sst@example.com'], 'Programa de prevención', "Línea uno\nLínea dos")
        );

        self::assertMatchesRegularExpression('/^From: Vitta Minds <comercial@example\.com>\r?$/m', $mime);
        self::assertMatchesRegularExpression('/^To: sst@example\.com\r?$/m', $mime);
        self::assertStringContainsStringIgnoringCase('Subject: =?utf-8?', $mime);
        self::assertStringNotContainsString('=0A', $mime);
        self::assertStringContainsString('charset=utf-8', $mime);
        self::assertStringNotContainsString('Bcc:', $mime);
        self::assertStringNotContainsString('PHPMailer', $mime);
    }

    public function testElBorradorPuedeCambiarElNombreDelRemitente(): void
    {
        $mime = (new ArmadorMime('comercial@example.com', 'Vitta Minds'))->armar(
            new Borrador(['sst@example.com'], 'Hola', 'Texto', null, 'Laura Gómez')
        );
        preg_match('/^From: (.+)$/m', $mime, $m);
        self::assertSame('Laura Gómez <comercial@example.com>', trim(mb_decode_mimeheader($m[1])));
    }

    public function testConHtmlIncluyeAlternativaEnTexto(): void
    {
        $mime = (new ArmadorMime('comercial@example.com', ''))->armar(
            new Borrador(['sst@example.com'], 'Hola', 'Versión en texto', '<p>Versión <b>HTML</b></p>')
        );
        self::assertStringContainsString('multipart/alternative', $mime);
        self::assertStringContainsString('text/plain', $mime);
        self::assertStringContainsString('text/html', $mime);
    }
}
