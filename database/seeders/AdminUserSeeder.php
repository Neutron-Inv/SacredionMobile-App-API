<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $email = env('ADMIN_EMAIL', 'admin@sacredion.com');
        $password = env('ADMIN_PASSWORD', 'SacredionLive12&&');

        $user = User::where('email', $email)->first();

        if ($user) {
            $user->forceFill([
                'is_admin' => true,
                'is_super_admin' => true,
                'password' => Hash::make($password),
            ])->save();

            $user->managedCors()->detach();

            return;
        }

        User::forceCreate([
            'first_name' => 'Admin',
            'last_name' => 'User',
            'user_name' => 'admin',
            'email' => $email,
            'password' => Hash::make($password),
            'email_verified_at' => now(),
            'is_admin' => true,
            'is_super_admin' => true,
            'auth_provider' => 'local',
        ]);
    }
}
