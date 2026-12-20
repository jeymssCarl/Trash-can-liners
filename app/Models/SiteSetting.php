<?php

namespace App\Models;

use App\Enums\CurrencyCode;
use App\Policies\SiteSettingPolicy;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'company_name',
    'currency_code',
    'company_email',
    'contact_number',
    'business_address',
    'business_hours',
    'short_description',
    'logo_alt_text',
    'facebook_url',
    'instagram_url',
    'linkedin_url',
])]
#[UsePolicy(SiteSettingPolicy::class)]
class SiteSetting extends Model
{
    public const SINGLETON_KEY = 1;

    protected $attributes = [
        'singleton_key' => self::SINGLETON_KEY,
    ];

    protected function casts(): array
    {
        return [
            'currency_code' => CurrencyCode::class,
        ];
    }

    public static function current(): self
    {
        return static::query()->where('singleton_key', self::SINGLETON_KEY)->first() ?? new self;
    }

    public static function businessCurrency(): ?CurrencyCode
    {
        $configured = static::current()->currency_code;

        if ($configured instanceof CurrencyCode) {
            return $configured;
        }

        $fallback = config('app.currency');

        return is_string($fallback) ? CurrencyCode::tryFrom(strtoupper(trim($fallback))) : null;
    }
}
