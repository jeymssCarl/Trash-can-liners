<?php

namespace App\Models;

use App\Policies\InquiryPolicy;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Attributes\Visible;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Gate;

#[Fillable(['note'])]
#[Visible(['id'])]
#[UsePolicy(InquiryPolicy::class)]
class InquiryNote extends Model
{
    protected static function booted(): void
    {
        static::creating(function (InquiryNote $note) {
            Gate::authorize('create', self::class);
            $note->user()->associate(auth()->user());
        });

        static::updating(function (InquiryNote $note) {
            Gate::authorize('update', $note);
            $note->user_id = $note->getOriginal('user_id');
            $note->inquiry_id = $note->getOriginal('inquiry_id');
        });

        static::deleting(fn (InquiryNote $note) => Gate::authorize('delete', $note));
    }

    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(Inquiry::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
