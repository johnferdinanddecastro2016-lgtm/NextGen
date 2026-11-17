<?php

namespace Database\Factories;

use App\Models\Booking;
use App\Models\Resource;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Booking> */
class BookingFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'resource_id' => Resource::factory(), 'created_by' => User::factory(),
            'guest_name' => fake()->name(), 'guest_email' => fake()->safeEmail(),
            'guest_email_verified_at' => now(),
            'guest_phone' => fake()->phoneNumber(), 'guest_address' => fake()->address(),
            'check_in' => today()->addDays(10), 'check_out' => today()->addDays(12),
            'status' => 'pending', 'total_amount' => 5000, 'deposit_amount' => 1750, 'source' => 'online',
        ];
    }
}
