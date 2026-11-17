<?php

namespace Database\Factories;

use App\Models\Resource;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<resource> */
class ResourceFactory extends Factory
{
    /** @return array{name: string, type: string, description: string, rate: int, capacity: int, amenities: list<string>, status: string, is_active: bool} */
    public function definition(): array
    {
        return [
            'name' => 'Room '.fake()->unique()->numberBetween(100, 999),
            'type' => 'Room',
            'description' => fake()->sentence(),
            'rate' => 2500,
            'capacity' => 4,
            'amenities' => ['Wi-Fi', 'Air conditioning'],
            'status' => 'available',
            'is_active' => true,
        ];
    }
}
