<?php

namespace App\Validation;

use App\Enums\ProductStatus;
use App\Enums\SizeUnit;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSpecification;
use Illuminate\Validation\Rule;

class CatalogRules
{
    public const IMAGE_MAX_KB = 2048;

    public const PRICE = ['nullable', 'numeric', 'decimal:0,2', 'between:0,9999999999.99'];

    public const SIZE_DIMENSION = ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999.99'];

    private const SORT_ORDER = ['sometimes', 'integer', 'between:0,4294967295'];

    private const SLUG = 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D';

    public static function category(?Category $category = null): array
    {
        return [
            'name' => ['required', 'string', 'max:150', Rule::unique('categories', 'name')->ignore($category)],
            'slug' => ['required', 'string', 'max:180', self::SLUG, Rule::unique('categories')->ignore($category)],
            'description' => ['nullable', 'string', 'max:15000'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => self::SORT_ORDER,
        ];
    }

    public static function product(?Product $product = null): array
    {
        return [
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->where('is_active', true)],
            'name' => ['required', 'string', 'max:200'],
            'slug' => ['required', 'string', 'max:220', self::SLUG, Rule::unique('products')->ignore($product)],
            'sku' => ['nullable', 'string', 'max:80', Rule::unique('products')->ignore($product)],
            'short_description' => ['nullable', 'string', 'max:500'],
            'price' => self::PRICE,
            'description' => ['nullable', 'string', 'max:15000'],
            'status' => ['sometimes', Rule::enum(ProductStatus::class)],
            'is_featured' => ['sometimes', 'boolean'],
            'sort_order' => self::SORT_ORDER,
        ];
    }

    public static function imageUpload(): array
    {
        return [
            'image' => ['bail', 'required', 'file', 'max:'.self::IMAGE_MAX_KB, 'image', 'mimes:jpg,jpeg,png,webp', 'extensions:jpg,jpeg,png,webp', 'dimensions:max_width=6000,max_height=6000'],
            'image_path' => ['missing'],
            'alt_text' => ['nullable', 'string', 'max:255'],
            'is_primary' => ['sometimes', 'boolean'],
            'sort_order' => self::SORT_ORDER,
        ];
    }

    public static function size(): array
    {
        return [
            'width' => self::SIZE_DIMENSION,
            'length' => self::SIZE_DIMENSION,
            'unit' => ['required', 'string', Rule::enum(SizeUnit::class)],
            'sort_order' => self::SORT_ORDER,
        ];
    }

    public static function specification(Product $product, ?ProductSpecification $specification = null): array
    {
        return [
            'specification_name' => [
                'required', 'string', 'max:120',
                Rule::unique('product_specifications')->where('product_id', $product->id)->ignore($specification),
            ],
            'specification_value' => ['required', 'string', 'max:15000'],
            'sort_order' => self::SORT_ORDER,
        ];
    }
}
