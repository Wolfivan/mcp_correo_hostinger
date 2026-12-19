<?php

declare(strict_types=1);

namespace McpCorreo\Buzon;

interface BuzonInterface
{
    /**
     * @return list<Correo> del más reciente al más antiguo
     * @throws BuzonNoDisponible
     */
    public function listar(string $carpeta, int $limite, bool $soloNoLeidos): array;

    /** @throws BuzonNoDisponible */
    public function leer(string $carpeta, int $uid): ?Correo;

    /**
     * Guarda el borrador en la carpeta de borradores. Nunca lo envía.
     * @return string carpeta donde quedó guardado
     * @throws BuzonNoDisponible
     */
    public function guardarBorrador(Borrador $borrador): string;
}
