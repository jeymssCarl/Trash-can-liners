<?php

namespace App\Validation;

use App\Enums\CurrencyCode;
use App\Models\User;
use Closure;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class SettingsRules
{
    public static function siteSettings(): array
    {
        return [
            'company_name' => ['nullable', 'string', 'max:200'],
            'currency_code' => ['nullable', 'string', Rule::enum(CurrencyCode::class)],
            'company_email' => ['nullable', 'email', 'max:254'],
            'contact_number' => ['nullable', 'string', 'max:40'],
            'business_address' => ['nullable', 'string', 'max:2000'],
            'business_hours' => ['nullable', 'string', 'max:255'],
            'short_description' => ['nullable', 'string', 'max:500'],
            'logo_alt_text' => ['nullable', 'string', 'max:255'],
            'facebook_url' => ['nullable', 'string', 'url:http,https', 'max:500'],
            'instagram_url' => ['nullable', 'string', 'url:http,https', 'max:500'],
            'linkedin_url' => ['nullable', 'string', 'url:http,https', 'max:500'],
            'logo_path' => ['missing'],
            'singleton_key' => ['missing'],
        ];
    }

    public static function profile(User $user, bool $emailChanged): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:254', Rule::unique('users', 'email')->ignore($user->id)],
            'current_password' => $emailChanged
                ? ['required', 'string', 'current_password:web']
                : ['nullable', 'string'],
        ];
    }

    public static function passwordChange(): array
    {
        return [
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => self::strongPassword(requireDifferentFromCurrent: true),
        ];
    }

    public static function newAdmin(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:254', Rule::unique('users', 'email')],
            'password' => self::strongPassword(requireDifferentFromCurrent: false),
            'current_password' => ['required', 'string', 'current_password:web'],
            'is_admin' => ['missing'],
        ];
    }

    /**
     * @return list<mixed>
     */
    public static function strongPassword(bool $requireDifferentFromCurrent): array
    {
        $rules = [
            'required',
            'string',
            'confirmed',
            Password::min(16)->letters()->mixedCase()->numbers(),
            static function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value)) {
                    return;
                }

                if (strlen($value) > 72) {
                    $fail('The password must not exceed 72 bytes.');
                }

                $dbPassword = (string) config('database.connections.mysql.password');
                $appKey = (string) config('app.key');

                if (($dbPassword !== '' && hash_equals($dbPassword, $value))
                    || ($appKey !== '' && hash_equals($appKey, $value))) {
                    $fail('Choose a password that is separate from application or database secrets.');
                }
            },
        ];

        if ($requireDifferentFromCurrent) {
            $rules[] = 'different:current_password';
        }

        return $rules;
    }
}
