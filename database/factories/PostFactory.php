<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Post;
use Laravel\Brainfuck\Database\Factory;

final class PostFactory extends Factory
{
    protected string $model = Post::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $suffix = bin2hex(random_bytes(4));

        return [
            'user_id' => null,
            'title' => 'A post about '.$suffix,
            'body' => 'Body '.$suffix.'. The tape has notes.',
            'image_path' => null,
            'published_at' => date('Y-m-d H:i:s'),
        ];
    }
}
