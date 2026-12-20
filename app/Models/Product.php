<?php

namespace App\Models;

use App\Enums\ProductStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['category_id', 'name', 'sku', 'short_description', 'description', 'price', 'status', 'is_featured', 'sort_order'])]
#[Hidden(['inquiryProducts'])]
class Product extends Model
{
    use HasFactory;

    protected $attributes = ['status' => 'draft', 'is_featured' => false, 'sort_order' => 0];

    protected function casts(): array
    {
        return ['status' => ProductStatus::class, 'price' => 'decimal:2', 'is_featured' => 'boolean', 'sort_order' => 'integer'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order')->orderBy('id');
    }

    public function primaryImage(): HasOne
    {
        return $this->hasOne(ProductImage::class)->where('is_primary', true);
    }

    public function specifications(): HasMany
    {
        return $this->hasMany(ProductSpecification::class)->orderBy('sort_order')->orderBy('id');
    }

    public function inquiryProducts(): HasMany
    {
        return $this->hasMany(InquiryProduct::class);
    }
}
