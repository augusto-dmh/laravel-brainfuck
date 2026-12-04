<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Feature;

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Database\Factories\CommentFactory;
use Database\Factories\PostFactory;
use Database\Factories\UserFactory;
use Laravel\Brainfuck\Testing\TestCase;

final class FactoryTest extends TestCase
{
    public function testTheDemoFactoriesBuildRelatedModels(): void
    {
        $this->migrate();

        $user = UserFactory::new()->create();
        self::assertInstanceOf(User::class, $user);
        self::assertSame(1, User::query()->count());

        $post = PostFactory::new()->create(['user_id' => $user->getKey(), 'title' => 'Pinned']);
        self::assertInstanceOf(Post::class, $post);
        $this->assertDatabaseHas('posts', ['id' => $post->getKey(), 'user_id' => $user->getKey()]);

        $comments = CommentFactory::new()->count(3)->createMany(['post_id' => $post->getKey()]);
        self::assertCount(3, $comments);
        self::assertSame(3, $post->comments()->count());

        $comment = $comments[0];
        self::assertInstanceOf(Comment::class, $comment);
        self::assertSame($post->getKey(), $comment->post?->getKey());
    }

    public function testFactoriesMakeUnsavedModels(): void
    {
        $post = PostFactory::new()->make(['title' => 'Draft']);

        self::assertInstanceOf(Post::class, $post);
        self::assertFalse($post->exists);
        self::assertSame('Draft', $post->getAttribute('title'));
    }
}
