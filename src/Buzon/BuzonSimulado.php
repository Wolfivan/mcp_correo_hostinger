<?php

declare(strict_types=1);

namespace McpCorreo\Buzon;

/** Buzón en memoria para pruebas y desarrollo local; nunca toca un servidor real. */
final class BuzonSimulado implements BuzonInterface
{
    /** @param array<string, list<Correo>> $carpetas */
    public function __construct(private array $carpetas = [])
    {
    }

    public static function conEjemplos(): self
    {
        $hoy = new \DateTimeImmutable('2026-12-19T09:00:00-05:00');
        return new self([
            'INBOX' => [
                new Correo(
                    3,
                    'gestion.humana@example.com',
                    'Re: Programa de bienestar para el equipo',
                    $hoy,
                    false,
                    "Hola, nos interesa la propuesta. ¿Podemos reunirnos el martes?"
                ),
                new Correo(
                    2,
                    'boletin@example.org',
                    'Novedades de diciembre',
                    $hoy->modify('-1 day'),
                    true,
                    'Boletín informativo.'
                ),
                new Correo(
                    1,
                    'sst@example.com',
                    'Solicitud de cotización',
                    $hoy->modify('-3 days'),
                    true,
                    'Buenos días, quisiera una cotización para 40 personas.',
                    ['requisitos.pdf']
                ),
            ],
        ]);
    }

    public function listar(string $carpeta, int $limite, bool $soloNoLeidos): array
    {
        $correos = $this->carpetas[$carpeta] ?? [];
        if ($soloNoLeidos) {
            $correos = array_values(array_filter($correos, static fn (Correo $c): bool => !$c->leido));
        }
        usort($correos, static fn (Correo $a, Correo $b): int => $b->fecha <=> $a->fecha);
        return array_slice($correos, 0, $limite);
    }

    /** @var list<Borrador> */
    public array $borradores = [];

    public function guardarBorrador(Borrador $borrador): string
    {
        $this->borradores[] = $borrador;
        return 'Drafts';
    }

    public function leer(string $carpeta, int $uid): ?Correo
    {
        foreach ($this->carpetas[$carpeta] ?? [] as $correo) {
            if ($correo->uid === $uid) {
                return $correo;
            }
        }
        return null;
    }
}
