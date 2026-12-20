<?php

namespace App\Services;

use App\Models\User;
use App\Policies\UserPolicy;
use App\Validation\SettingsRules;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AdminAccountManager
{
    public function updateProfile(User $user, array $data, string $errorPrefix = ''): User
    {
        Gate::authorize('update', $user);

        $input = [
            'name' => isset($data['name']) && is_string($data['name']) ? trim($data['name']) : '',
            'email' => isset($data['email']) && is_string($data['email']) ? Str::lower(trim($data['email'])) : '',
            'current_password' => $data['current_password'] ?? null,
        ];

        $emailChanged = $input['email'] !== Str::lower($user->email);
        $validator = Validator::make($input, SettingsRules::profile($user, $emailChanged));

        if ($validator->fails()) {
            throw $this->prefixedValidationException($validator->errors()->getMessages(), $errorPrefix);
        }

        $validated = $validator->validated();

        try {
            return DB::transaction(function () use ($user, $validated): User {
                $locked = User::lockForUpdate()->findOrFail($user->id);
                $locked->name = $validated['name'];
                $locked->email = $validated['email'];
                $locked->save();

                return $locked->refresh();
            });
        } catch (UniqueConstraintViolationException) {
            throw $this->prefixedValidationException([
                'email' => ['This email address is already in use.'],
            ], $errorPrefix);
        }
    }

    public function changePassword(User $user, array $data, string $errorPrefix = ''): User
    {
        Gate::authorize('update', $user);

        $validator = Validator::make($data, SettingsRules::passwordChange());

        if ($validator->fails()) {
            throw $this->prefixedValidationException($validator->errors()->getMessages(), $errorPrefix);
        }

        $validated = $validator->validated();

        $updated = DB::transaction(function () use ($user, $validated): User {
            $locked = User::lockForUpdate()->findOrFail($user->id);
            $locked->password = $validated['password'];
            $locked->save();

            return $locked->refresh();
        });

        // Keep the current session valid under AuthenticateSession while invalidating other sessions.
        if (request()->hasSession()) {
            request()->session()->put('password_hash_web', $updated->getAuthPassword());
        }

        return $updated;
    }

    public function createAdmin(array $data, string $errorPrefix = ''): User
    {
        Gate::authorize('create', User::class);

        if (isset($data['name']) && is_string($data['name'])) {
            $data['name'] = trim($data['name']);
        }
        if (isset($data['email']) && is_string($data['email'])) {
            $data['email'] = Str::lower(trim($data['email']));
        }

        $validator = Validator::make($data, SettingsRules::newAdmin());

        if ($validator->fails()) {
            throw $this->prefixedValidationException($validator->errors()->getMessages(), $errorPrefix);
        }

        $validated = $validator->validated();

        try {
            return DB::transaction(function () use ($validated): User {
                $admin = new User([
                    'name' => $validated['name'],
                    'email' => $validated['email'],
                ]);
                $admin->password = $validated['password'];
                $admin->is_admin = true;
                $admin->save();

                return $admin->refresh();
            });
        } catch (UniqueConstraintViolationException) {
            throw $this->prefixedValidationException([
                'email' => ['This email address is already in use.'],
            ], $errorPrefix);
        }
    }

    public function deleteAdmin(User $target, string $currentPassword): bool
    {
        Gate::authorize('delete', $target);

        Validator::make(
            ['current_password' => $currentPassword],
            ['current_password' => ['required', 'string', 'current_password:web']],
        )->validate();

        try {
            return DB::transaction(function () use ($target): bool {
                $locked = User::lockForUpdate()->find($target->id);

                if (! $locked || $locked->is_admin !== true) {
                    return false;
                }

                if ($locked->is(auth()->user())
                    || $locked->id === UserPolicy::originalAdminId()
                    || $locked->inquiryNotes()->exists()
                    || User::query()->where('is_admin', true)->count() <= 1) {
                    return false;
                }

                return (bool) $locked->delete();
            });
        } catch (QueryException $error) {
            if ($target->inquiryNotes()->exists()) {
                return false;
            }

            throw $error;
        }
    }

    /**
     * @param  array<string, list<string>>  $messages
     */
    private function prefixedValidationException(array $messages, string $prefix): ValidationException
    {
        if ($prefix === '') {
            return ValidationException::withMessages($messages);
        }

        $mapped = collect($messages)->mapWithKeys(
            fn (array $errors, string $key): array => ["{$prefix}.{$key}" => $errors]
        )->all();

        return ValidationException::withMessages($mapped);
    }
}
