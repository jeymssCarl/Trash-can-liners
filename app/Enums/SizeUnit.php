<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum SizeUnit: string implements HasLabel
{
    case Inches = 'in';
    case Centimeters = 'cm';

    public function getLabel(): string
    {
        return $this->value;
    }

    public function fullLabel(): string
    {
        return match ($this) {
            self::Inches => 'Inches (in)',
            self::Centimeters => 'Centimeters (cm)',
        };
    }
}
