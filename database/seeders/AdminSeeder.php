<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('admin.email');
        $password = config('admin.password');

        if (!$email || !$password || strlen($password) < 12) {
            throw new \RuntimeException(
                'ADMIN_EMAIL and ADMIN_PASSWORD (minimum 12 characters) are required.'
            );
        }

        User::firstOrCreate(
            ['email' => $email],
            [
                'name' => 'Airfly Administrator',
                'password' => Hash::make($password),
            ]
        );
    }
}
