<?php

namespace App\Services;

use App\Models\SiteSetting;
use App\Validation\CatalogRules;
use App\Validation\SettingsRules;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class SiteSettingsManager
{
    public static function revision(SiteSetting $setting): string
    {
        return hash('sha256', serialize($setting->exists ? $setting->getAttributes() : []));
    }

    public function save(array $data, ?string $revision = null): SiteSetting
    {
        $existing = SiteSetting::current();
        $existing->exists
            ? Gate::authorize('update', $existing)
            : Gate::authorize('create', SiteSetting::class);

        $normalized = $this->normalizeTextFields($data);
        $logoInput = $this->extractLogoInput($data['logo'] ?? null);
        $validator = Validator::make(Arr::except($normalized, ['logo']), SettingsRules::siteSettings());

        if ($validator->fails()) {
            $messages = collect($validator->errors()->getMessages())->mapWithKeys(
                fn (array $errors, string $key): array => ["data.{$key}" => $errors]
            )->all();

            throw ValidationException::withMessages($messages);
        }

        $validated = $validator->validated();
        $newLogoPath = null;
        $obsoleteLogoPath = null;

        try {
            $saved = DB::transaction(function () use ($validated, $logoInput, $revision, &$newLogoPath, &$obsoleteLogoPath): SiteSetting {
                $locked = SiteSetting::query()
                    ->where('singleton_key', SiteSetting::SINGLETON_KEY)
                    ->lockForUpdate()
                    ->first();

                $current = $locked ?? new SiteSetting;

                if ($revision !== null && self::revision($current) !== $revision) {
                    throw ValidationException::withMessages([
                        'data.company_name' => 'Website settings changed in another session. Reload before saving.',
                    ]);
                }

                $current->fill($validated);
                $current->singleton_key = SiteSetting::SINGLETON_KEY;

                if ($logoInput instanceof UploadedFile) {
                    $newLogoPath = $this->storeLogo($logoInput);
                    if (filled($current->logo_path)) {
                        $obsoleteLogoPath = $current->logo_path;
                    }
                    $current->logo_path = $newLogoPath;
                } elseif (is_string($logoInput) && $logoInput !== '') {
                    if ($current->logo_path !== $logoInput || ! Storage::disk('public')->exists($logoInput)) {
                        throw ValidationException::withMessages([
                            'data.logo' => 'The saved logo could not be verified. Upload a new logo or clear this field.',
                        ]);
                    }
                } else {
                    if (filled($current->logo_path)) {
                        $obsoleteLogoPath = $current->logo_path;
                    }
                    $current->logo_path = null;
                }

                $current->save();

                return $current->refresh();
            });
        } catch (Throwable $error) {
            if ($newLogoPath !== null) {
                $this->removeLogo($newLogoPath);
            }

            throw $error;
        }

        if ($obsoleteLogoPath !== null) {
            $this->removeLogo($obsoleteLogoPath);
        }

        return $saved;
    }

    private function normalizeTextFields(array $data): array
    {
        $fields = [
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
        ];

        foreach ($fields as $field) {
            if (! array_key_exists($field, $data)) {
                continue;
            }
            if ($data[$field] instanceof \BackedEnum) {
                $data[$field] = $data[$field]->value;
            }
            if (is_string($data[$field])) {
                $trimmed = trim($data[$field]);
                $data[$field] = $trimmed === '' ? null : $trimmed;
            }
        }

        return $data;
    }

    private function extractLogoInput(mixed $raw): UploadedFile|string|null
    {
        if (is_array($raw)) {
            $raw = collect($raw)->first();
        }

        if ($raw instanceof UploadedFile) {
            return $raw;
        }

        if (is_string($raw)) {
            $trimmed = trim($raw);

            return $trimmed === '' ? null : $trimmed;
        }

        return null;
    }

    private function storeLogo(UploadedFile $file): string
    {
        $invalid = ['data.logo' => 'Use a valid JPEG, PNG or WebP image up to 2 MiB and 6,000 pixels per side.'];

        if (Validator::make(['image' => $file], CatalogRules::imageUpload())->fails()) {
            throw ValidationException::withMessages($invalid);
        }

        $bytes = $file->get();
        $type = @getimagesizefromstring($bytes)[2] ?? null;
        $extension = match ($type) {
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_WEBP => 'webp',
            default => null,
        };
        $original = strtolower($file->getClientOriginalExtension());

        if (! $extension || $extension !== ($original === 'jpeg' ? 'jpg' : $original) || ! @imagecreatefromstring($bytes)) {
            throw ValidationException::withMessages($invalid);
        }

        $path = 'site/'.Str::uuid().'.'.$extension;

        try {
            $disk = Storage::disk('public');
            $stored = $disk->put($path, $bytes) && $disk->size($path) === strlen($bytes);
        } catch (Throwable) {
            $stored = false;
        }

        if (! $stored) {
            throw ValidationException::withMessages([
                'data.logo' => 'The logo could not be stored. Check storage permissions and try again.',
            ]);
        }

        return $path;
    }

    private function removeLogo(string $path): void
    {
        try {
            retry(3, function () use ($path): void {
                if (! Storage::disk('public')->delete($path)) {
                    throw new RuntimeException('Logo cleanup failed.');
                }
            }, 100);
        } catch (Throwable) {
            Log::warning('Site logo cleanup needs attention.', ['file' => basename($path)]);
        }
    }
}
