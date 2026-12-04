<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Laravel\Brainfuck\Database\Seeder;
use Laravel\Brainfuck\Foundation\Application;

final class PostSeeder extends Seeder
{
    public function run(): void
    {
        if (Post::query()->count() > 0) {
            return;
        }

        $application = Application::instance();
        $hasUsers = $application !== null && $application->db()->schema()->hasTable('users');
        $author = $hasUsers ? User::query()->where('email', 'demo@example.com')->first() : null;
        $authorId = $author instanceof User ? (int) $author->getKey() : null;

        $posts = [
            [
                'title' => 'Brainfuck is a full-stack language now',
                'body' => 'Eight instructions, thirty thousand cells and a surprisingly complete HTTP stack. This post lives in SQLite and is rendered by a Brainfuck template.',
                'published_at' => date('Y-m-d H:i:s'),
            ],
            [
                'title' => 'Why the tape is the database of the soul',
                'body' => 'Every byte is a decision. The pointer only moves because you told it to. Compare that to your average ORM.',
                'published_at' => date('Y-m-d H:i:s', time() - 86400),
            ],
        ];

        foreach ($posts as $attributes) {
            if ($authorId !== null) {
                $attributes['user_id'] = $authorId;
            }

            $post = Post::create($attributes);

            Comment::create([
                'post_id' => $post->getKey(),
                'author' => 'A concerned reader',
                'body' => 'I came for the joke and stayed for the query builder.',
            ]);
        }
    }
}
