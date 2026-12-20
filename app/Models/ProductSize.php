<?php

namespace App\Models;

use App\Enums\SizeUnit;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['width', 'length', 'unit', 'sort_order'])]
class ProductSize extends Model
{
    protected $attributes = [
        'unit' => 'in',
        'sort_order' => 0,
    ];

    protected function casts(): array
    {
        return [
            'width' => 'decimal:2',
            'length' => 'decimal:2',
            'unit' => SizeUnit::class,
            'sort_order' => 'integer',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function formatted(): string
    {
        $w = self::trimDimension((string) $this->width);
        $l = self::trimDimension((string) $this->length);
        $unit = $this->unit instanceof SizeUnit ? $this->unit->value : (string) $this->unit;

        return "{$w} × {$l} {$unit}";
    }

    public static function trimDimension(string $value): string
    {
        $trimmed = trim($value);
        if (str_contains($trimmed, '.')) {
            return rtrim(rtrim($trimmed, '0'), '.');
        }

        return $trimmed;
    }

    public static function canonicalKey(string|int|float $width, string|int|float $length, string|SizeUnit $unit): string
    {
        $unitValue = $unit instanceof SizeUnit ? $unit->value : strtolower(trim($unit));

        return self::canonicalDimension((string) $width)
            .'|'.self::canonicalDimension((string) $length)
            .'|'.$unitValue;
    }

    public static function canonicalDimension(string $value): string
    {
        $clean = trim($value);
        if (! preg_match('/^\d+(?:\.\d{1,2})?$/', $clean)) {
            return $clean;
        }

        [$integer, $fraction] = array_pad(explode('.', $clean, 2), 2, '00');
        $integer = ltrim($integer, '0');

        return ($integer === '' ? '0' : $integer).'.'.str_pad(substr($fraction, 0, 2), 2, '0');
    }
}
