<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Laravel\Brainfuck\Database\Seeder;
use Laravel\Brainfuck\Support\Facades\Hash;

final class UserSeeder extends Seeder
{
    public function run(): void
    {
        if (User::query()->where('email', 'demo@example.com')->exists()) {
            return;
        }

        User::create([
            'name' => 'Demo User',
            'email' => 'demo@example.com',
            'password' => Hash::make('password'),
        ]);
    }
}
