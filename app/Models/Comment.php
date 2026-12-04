<?php

declare(strict_types=1);

namespace App\Models;

use Laravel\Brainfuck\Database\Model;
use Laravel\Brainfuck\Database\Relations\BelongsTo;

final class Comment extends Model
{
    protected string $table = 'comments';

    /** @var list<string> */
    protected array $fillable = ['post_id', 'user_id', 'author', 'body'];

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class, 'post_id', 'id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }
}
