<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\User;
use Laravel\Brainfuck\Database\Factory;
use Laravel\Brainfuck\Support\Facades\Hash;

final class UserFactory extends Factory
{
    protected string $model = User::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $suffix = bin2hex(random_bytes(4));

        return [
            'name' => 'Tape User '.$suffix,
            'email' => 'user-'.$suffix.'@example.test',
            'password' => Hash::make('password'),
        ];
    }
}
