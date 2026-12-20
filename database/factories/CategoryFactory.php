<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class CategoryFactory extends Factory
{
    public function definition(): array
    {
        $id = fake()->unique()->uuid();

        return ['name' => 'Test category '.$id, 'slug' => 'test-category-'.$id];
    }
}
