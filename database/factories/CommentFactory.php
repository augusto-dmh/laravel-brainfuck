<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Comment;
use Laravel\Brainfuck\Database\Factory;

/**
 * Supply post_id when creating: comments.post_id is required.
 */
final class CommentFactory extends Factory
{
    protected string $model = Comment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $suffix = bin2hex(random_bytes(4));

        return [
            'user_id' => null,
            'author' => 'Reader '.$suffix,
            'body' => 'Comment '.$suffix.' from the tape.',
        ];
    }
}
