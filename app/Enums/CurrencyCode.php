<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum CurrencyCode: string implements HasLabel
{
    case USD = 'USD';
    case PHP = 'PHP';
    case CAD = 'CAD';
    case EUR = 'EUR';
    case GBP = 'GBP';
    case AUD = 'AUD';

    public function symbol(): string
    {
        return match ($this) {
            self::USD => '$',
            self::PHP => '₱',
            self::CAD => 'CA$',
            self::EUR => '€',
            self::GBP => '£',
            self::AUD => 'A$',
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::USD => 'USD ($) — US Dollar',
            self::PHP => 'PHP (₱) — Philippine Peso',
            self::CAD => 'CAD (CA$) — Canadian Dollar',
            self::EUR => 'EUR (€) — Euro',
            self::GBP => 'GBP (£) — British Pound',
            self::AUD => 'AUD (A$) — Australian Dollar',
        };
    }

    /**
     * Format a fixed-point decimal price string without floating-point precision loss.
     */
    public static function formatDecimal(?string $price, ?self $currency): ?string
    {
        if ($price === null || $price === '') {
            return null;
        }

        $normalized = trim($price);
        if (! preg_match('/^\d+(?:\.\d{1,2})?$/', $normalized)) {
            return $normalized;
        }

        [$integer, $fraction] = array_pad(explode('.', $normalized, 2), 2, '00');
        $fraction = str_pad(substr($fraction, 0, 2), 2, '0');
        $integer = ltrim($integer, '0');
        if ($integer === '') {
            $integer = '0';
        }

        $grouped = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $integer) ?? $integer;
        $formatted = "{$grouped}.{$fraction}";

        return $currency !== null
            ? "{$currency->symbol()}{$formatted}"
            : $formatted;
    }
}
