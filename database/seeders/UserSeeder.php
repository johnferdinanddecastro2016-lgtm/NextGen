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
        $email = config('auth.admin.email');
        $password = config('auth.admin.password');

        if (! is_string($email) || $email === '' || ! is_string($password) || $password === '') {
            throw new \RuntimeException('Set ADMIN_EMAIL and ADMIN_PASSWORD before seeding the admin account.');
        }

        User::updateOrCreate(
            ['username' => 'admin'],
            [
                'name' => 'Pascual Resort Admin',
                'email' => $email,
                'role' => 'owner',
                'phone' => '09171234567',
                'password' => Hash::make($password),
            ]
        );

    }
}
