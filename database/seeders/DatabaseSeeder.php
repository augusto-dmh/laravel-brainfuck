<?php

declare(strict_types=1);

namespace Database\Seeders;

use Laravel\Brainfuck\Database\Seeder;

final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(PostSeeder::class);
        $this->call(UserSeeder::class);
    }
}
