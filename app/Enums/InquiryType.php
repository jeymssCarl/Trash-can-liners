<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum InquiryType: string implements HasColor, HasLabel
{
    case General = 'general';
    case Quote = 'quote';

    public function getLabel(): string
    {
        return match ($this) {
            self::General => 'General Inquiry',
            self::Quote => 'Quote Request',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::General => 'gray',
            self::Quote => 'primary',
        };
    }
}
