<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('Development accounts are disabled outside local/testing.');
        }
        User::firstOrCreate(
            ['email' => 'admin@nextgenpascualresort.com'],
            [
                'name' => 'Pascual Resort Admin',
                'username' => 'admin',
                'role' => 'owner',
                'phone' => '09171234567',
                'password' => Hash::make('password123'),
            ]
        );

    }
}
