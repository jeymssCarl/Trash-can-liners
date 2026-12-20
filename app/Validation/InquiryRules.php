<?php

namespace App\Validation;

use App\Enums\InquiryStatus;
use App\Enums\InquiryType;
use App\Enums\ProductStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Validation\Rule;

class InquiryRules
{
    public static function submission(): array
    {
        return [
            'inquiry_type' => ['required', 'string', Rule::enum(InquiryType::class)],
            'customer_name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:254'],
            'phone' => ['nullable', 'string', 'max:40'],
            'company_name' => ['nullable', 'string', 'max:200'],
            'message' => ['required', 'string', 'max:10000'],
            'status' => ['missing'],
            'inquiry_reference' => ['missing'],
            'notes' => ['missing'],
            'products' => ['required_if:inquiry_type,quote', 'prohibited_unless:inquiry_type,quote', 'array', 'list', 'min:1'],
            'products.*' => ['array:product_id,requested_quantity,quantity_unit,additional_notes'],
            'products.*.product_id' => [
                'required', 'integer', 'distinct',
                Rule::exists('products', 'id')
                    ->where('status', ProductStatus::Published->value)
                    ->where(fn (Builder $query) => $query->whereIn('category_id',
                        fn (Builder $categories) => $categories->select('id')->from('categories')->where('is_active', true)
                    )),
            ],
            'products.*.requested_quantity' => ['nullable', 'numeric', 'decimal:0,3', 'between:0.001,999999999.999'],
            'products.*.quantity_unit' => ['nullable', 'string', 'max:50'],
            'products.*.additional_notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public static function status(): array
    {
        return ['status' => ['required', Rule::enum(InquiryStatus::class)]];
    }

    public static function note(): array
    {
        return ['note' => ['required', 'string', 'max:10000'], 'user_id' => ['missing']];
    }
}
