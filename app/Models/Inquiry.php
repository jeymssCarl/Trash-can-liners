<?php

namespace App\Models;

use App\Enums\InquiryStatus;
use App\Enums\InquiryType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Visible;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

#[Fillable(['inquiry_type', 'customer_name', 'email', 'phone', 'company_name', 'message'])]
#[Visible(['id'])]
class Inquiry extends Model
{
    use HasFactory;

    protected $attributes = ['status' => 'new'];

    protected function casts(): array
    {
        return ['inquiry_type' => InquiryType::class, 'status' => InquiryStatus::class];
    }

    protected static function booted(): void
    {
        static::creating(function (Inquiry $inquiry) {
            $inquiry->inquiry_reference = (string) Str::ulid();
        });

        static::updating(function (Inquiry $inquiry) {
            if ($inquiry->isDirty('inquiry_type') && $inquiry->inquiry_type === InquiryType::General
                && $inquiry->inquiryProducts()->exists()) {
                throw ValidationException::withMessages(['inquiry_type' => 'An inquiry with products must remain a quote.']);
            }
        });
    }

    public function inquiryProducts(): HasMany
    {
        return $this->hasMany(InquiryProduct::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(InquiryNote::class)->orderBy('created_at')->orderBy('id');
    }
}
