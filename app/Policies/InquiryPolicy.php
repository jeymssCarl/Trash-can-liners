<?php

namespace App\Policies;

use App\Models\Inquiry;
use App\Models\InquiryNote;
use App\Models\InquiryProduct;
use App\Models\User;

class InquiryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_admin === true;
    }

    public function view(User $user, Inquiry|InquiryProduct|InquiryNote $record): bool
    {
        return $user->is_admin === true;
    }

    public function create(User $user): bool
    {
        return $user->is_admin === true;
    }

    public function update(User $user, Inquiry|InquiryProduct|InquiryNote $record): bool
    {
        return $user->is_admin === true;
    }

    public function delete(User $user, Inquiry|InquiryProduct|InquiryNote $record): bool
    {
        return $user->is_admin === true;
    }
}
