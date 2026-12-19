<?php

declare(strict_types=1);

namespace McpCorreo\Buzon;

final class Correo
{
    /** @param list<string> $adjuntos nombres de archivo, sin contenido */
    public function __construct(
        public readonly int $uid,
        public readonly string $remitente,
        public readonly string $asunto,
        public readonly \DateTimeImmutable $fecha,
        public readonly bool $leido,
        public readonly string $cuerpo = '',
        public readonly array $adjuntos = [],
    ) {
    }

    /** @return array<string, mixed> */
    public function resumen(): array
    {
        return [
            'uid' => $this->uid,
            'remitente' => $this->remitente,
            'asunto' => $this->asunto,
            'fecha' => $this->fecha->format(\DATE_ATOM),
            'leido' => $this->leido,
        ];
    }
}
