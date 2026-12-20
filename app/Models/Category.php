<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable(['name', 'description', 'is_active', 'sort_order'])]
class Category extends Model
{
    use HasFactory;

    protected $attributes = ['is_active' => true, 'sort_order' => 0];

    protected static function booted(): void
    {
        static::creating(function (Category $category): void {
            if (filled($category->slug)) {
                return;
            }

            $base = Str::slug($category->name);
            if ($base === '') {
                $base = 'category';
            }

            $category->slug = rtrim(substr($base, 0, 180), '-');

            for ($number = 2; static::where('slug', $category->slug)->exists(); $number++) {
                $suffix = '-'.$number;
                $category->slug = rtrim(substr($base, 0, 180 - strlen($suffix)), '-').$suffix;
            }
        });
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}
