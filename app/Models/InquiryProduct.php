<?php

namespace App\Models;

use App\Enums\InquiryType;
use App\Policies\InquiryPolicy;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Attributes\Visible;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

#[Fillable(['product_id', 'requested_quantity', 'quantity_unit', 'additional_notes'])]
#[Visible(['id'])]
#[UsePolicy(InquiryPolicy::class)]
class InquiryProduct extends Model
{
    protected function casts(): array
    {
        return ['requested_quantity' => 'decimal:3'];
    }

    protected static function booted(): void
    {
        static::saving(function (InquiryProduct $item) {
            if (! $item->inquiry()->where('inquiry_type', InquiryType::Quote)->exists()) {
                throw ValidationException::withMessages(['inquiry_id' => 'Only quotes can include products.']);
            }
        });
    }

    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(Inquiry::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
