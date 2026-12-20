<?php

namespace App\Models;

use App\Policies\SiteSettingPolicy;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'company_name',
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

    public static function current(): self
    {
        return static::query()->where('singleton_key', self::SINGLETON_KEY)->first() ?? new self;
    }
}
