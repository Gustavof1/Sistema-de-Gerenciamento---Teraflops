<?php

namespace App\Support;

/**
 * Dinheiro é sempre INTEGER em centavos no banco.
 * Esta classe é o único lugar que converte para exibição.
 */
class Money
{
    /** 125090 => "R$ 1.250,90" */
    public static function brl(?int $cents): string
    {
        return 'R$ ' . number_format(((int) $cents) / 100, 2, ',', '.');
    }

    /** 125090 => 1250.90  (para preencher formulários) */
    public static function toDecimal(?int $cents): float
    {
        return round(((int) $cents) / 100, 2);
    }

    /** "1250,90" ou 1250.90 => 125090 */
    public static function toCents(mixed $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }
        if (is_string($value)) {
            $value = str_replace(['R$', ' ', '.'], '', $value);
            $value = str_replace(',', '.', $value);
        }
        return (int) round(((float) $value) * 100);
    }
}
