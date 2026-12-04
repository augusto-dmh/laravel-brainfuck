<?php

declare(strict_types=1);

namespace App\Models;

use Laravel\Brainfuck\Database\Model;
use Laravel\Brainfuck\Database\Relations\BelongsTo;
use Laravel\Brainfuck\Database\Relations\HasMany;

final class Post extends Model
{
    protected string $table = 'posts';

    /** @var list<string> */
    protected array $fillable = ['user_id', 'title', 'body', 'image_path', 'published_at'];

    /** @var array<string, string> */
    protected array $casts = [
        'published_at' => 'datetime',
    ];

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class, 'post_id', 'id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function imageUrl(): ?string
    {
        $path = $this->getAttribute('image_path');

        return is_string($path) && $path !== '' ? '/storage/'.ltrim($path, '/') : null;
    }
}
