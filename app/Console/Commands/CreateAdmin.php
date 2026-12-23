<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class CreateAdmin extends Command
{
    protected $signature = 'admin:create';

    protected $description = 'Create or update the AirFly admin account';

    public function handle()
    {
        $email = env('ADMIN_EMAIL');
        $password = env('ADMIN_PASSWORD');

        if (!$email || !$password) {
            $this->error('ADMIN_EMAIL or ADMIN_PASSWORD is missing.');
            return 1;
        }

        $admin = User::where('email', $email)->first();

        if ($admin) {
            $this->info('Admin account already exists. No changes made.');
            return 0;
        }

        User::create([
            'name' => 'AirFly Admin',
            'email' => $email,
            'password' => Hash::make($password),
        ]);

        $this->info('Admin account created successfully.');

        return 0;
    }
}
