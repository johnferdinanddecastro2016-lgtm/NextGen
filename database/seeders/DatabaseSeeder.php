<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('Sample data and development accounts are disabled outside local/testing.');
        }
        $this->call(UserSeeder::class);
        $this->call(ResourceSeeder::class);
        $this->call(BookingSeeder::class);
    }
}
