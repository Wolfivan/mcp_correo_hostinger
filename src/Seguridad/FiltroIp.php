<?php

declare(strict_types=1);

namespace McpCorreo\Seguridad;

/** Acepta solo direcciones IPv4 dentro de los rangos CIDR configurados. */
final class FiltroIp
{
    /** @var list<array{int, int}> */
    private array $rangos = [];

    /** @param list<string> $rangosCidr */
    public function __construct(array $rangosCidr)
    {
        foreach ($rangosCidr as $cidr) {
            $cidr = trim($cidr);
            if ($cidr === '') {
                continue;
            }
            [$red, $bits] = array_pad(explode('/', $cidr, 2), 2, '32');
            $ip = ip2long($red);
            if ($ip === false || !ctype_digit($bits) || (int) $bits > 32) {
                throw new \InvalidArgumentException("Rango de IP inválido: {$cidr}");
            }
            $mascara = (int) $bits === 0 ? 0 : (~0 << (32 - (int) $bits)) & 0xFFFFFFFF;
            $this->rangos[] = [$ip & $mascara, $mascara];
        }
    }

    public static function desdeTexto(string $lista): self
    {
        return new self(explode(',', $lista));
    }

    public function permite(string $ip): bool
    {
        $valor = ip2long($ip);
        if ($valor === false) {
            return false;
        }
        foreach ($this->rangos as [$red, $mascara]) {
            if (($valor & $mascara) === $red) {
                return true;
            }
        }
        return false;
    }
}
