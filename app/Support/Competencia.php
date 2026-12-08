<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Stringable;

/**
 * Competencia mensal no formato YYYY-MM.
 *
 * O formato '!Y-m' zera os campos nao informados; sem ele o Carbon usaria o
 * dia de hoje e, nos dias 29 a 31, transbordaria para o mes seguinte.
 */
final class Competencia implements Stringable
{
    private function __construct(
        private readonly CarbonImmutable $mes,
    ) {}

    public static function de(string $valor): self
    {
        return new self(CarbonImmutable::createFromFormat('!Y-m', $valor));
    }

    public function anterior(): self
    {
        return new self($this->mes->subMonth());
    }

    /**
     * Lista os ultimos meses ate esta competencia, em ordem crescente.
     *
     * @return list<string>
     */
    public function ultimos(int $quantidade): array
    {
        $competencias = [];

        for ($indice = $quantidade - 1; $indice >= 0; $indice--) {
            $competencias[] = $this->mes->subMonths($indice)->format('Y-m');
        }

        return $competencias;
    }

    public function __toString(): string
    {
        return $this->mes->format('Y-m');
    }
}
