<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('camar.super_admin.email');
        $password = config('camar.super_admin.password');

        User::updateOrCreate(
            ['email' => $email],
            [
                'name' => config('camar.super_admin.name'),
                'password' => Hash::make($password),
                'role' => 'super_admin',
                'account_category' => 'personal',
                'status' => 'verified',
                'verified_at' => now(),
            ]
        );
    }
}
