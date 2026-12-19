<?php

declare(strict_types=1);

namespace McpCorreo\Buzon;

interface BuzonInterface
{
    /** @return list<Correo> del más reciente al más antiguo */
    public function listar(string $carpeta, int $limite, bool $soloNoLeidos): array;

    public function leer(string $carpeta, int $uid): ?Correo;
}
