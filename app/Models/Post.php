<?php

declare(strict_types=1);

namespace App\Models;

use Laravel\Brainfuck\Database\Model;
use Laravel\Brainfuck\Database\Relations\HasMany;

final class Post extends Model
{
    protected string $table = 'posts';

    /** @var list<string> */
    protected array $fillable = ['title', 'body', 'published_at'];

    /** @var array<string, string> */
    protected array $casts = [
        'published_at' => 'datetime',
    ];

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class, 'post_id', 'id');
    }
}
