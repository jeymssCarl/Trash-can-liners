<?php

namespace App\Policies;

use App\Models\Category;
use App\Models\User;

class CategoryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_admin === true;
    }

    public function view(User $user, Category $category): bool
    {
        return $user->is_admin === true;
    }

    public function create(User $user): bool
    {
        return $user->is_admin === true;
    }

    public function update(User $user, Category $category): bool
    {
        return $user->is_admin === true;
    }

    public function delete(User $user, Category $category): bool
    {
        return $user->is_admin === true && ! $category->products()->exists();
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
