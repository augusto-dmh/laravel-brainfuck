<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Unit;

use Laravel\Brainfuck\Support\Str;
use PHPUnit\Framework\TestCase;

final class StrTest extends TestCase
{
    public function testSnakeAndStudly(): void
    {
        self::assertSame('blog_post', Str::snake('BlogPost'));
        self::assertSame('blog_post', Str::snake('blog post'));
        self::assertSame('BlogPost', Str::studly('blog_post'));
        self::assertSame('blogPost', Str::camel('blog-post'));
        self::assertSame('Post', Str::classBasename('App\\Models\\Post'));
    }

    public function testPlural(): void
    {
        self::assertSame('posts', Str::plural('post'));
        self::assertSame('categories', Str::plural('category'));
        self::assertSame('boxes', Str::plural('box'));
        self::assertSame('dishes', Str::plural('dish'));
        self::assertSame('days', Str::plural('day'));
        self::assertSame('sheep', Str::plural('sheep'));
    }
}
