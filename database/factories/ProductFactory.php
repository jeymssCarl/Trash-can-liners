<?php

namespace Database\Factories;

use App\Enums\ProductStatus;
use App\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;

class ProductFactory extends Factory
{
    public function definition(): array
    {
        $id = fake()->unique()->uuid();

        return [
            'category_id' => Category::factory(),
            'name' => 'Test product '.$id,
            'slug' => 'test-product-'.$id,
        ];
    }

    public function published(): static
    {
        return $this->state(['status' => ProductStatus::Published]);
    }
}
