<?php

namespace Database\Factories;

use App\Enums\InquiryType;
use Illuminate\Database\Eloquent\Factories\Factory;

class InquiryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'inquiry_type' => InquiryType::General->value,
            'customer_name' => 'Test Visitor',
            'email' => 'visitor@example.test',
            'message' => 'Fictional inquiry for automated testing.',
        ];
    }

    public function quote(): static
    {
        return $this->state(['inquiry_type' => InquiryType::Quote->value]);
    }
}
