<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public static function originalAdminId(): ?int
    {
        $id = User::query()
            ->where('is_admin', true)
            ->orderBy('id')
            ->value('id');

        return $id !== null ? (int) $id : null;
    }

    public function viewAny(User $user): bool
    {
        return $user->is_admin === true;
    }

    public function view(User $user, User $target): bool
    {
        return $user->is_admin === true && $target->is_admin === true;
    }

    public function create(User $user): bool
    {
        return $user->is_admin === true;
    }

    public function update(User $user, User $target): bool
    {
        return $user->is_admin === true && $user->is($target);
    }

    public function delete(User $user, User $target): bool
    {
        if ($user->is_admin !== true || $target->is_admin !== true) {
            return false;
        }

        if ($user->is($target)) {
            return false;
        }

        if ($target->id === self::originalAdminId()) {
            return false;
        }

        if ($target->inquiryNotes()->exists()) {
            return false;
        }

        return User::query()->where('is_admin', true)->count() > 1;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
