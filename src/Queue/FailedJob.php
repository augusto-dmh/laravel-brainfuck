<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Queue;

use Laravel\Brainfuck\Database\Model;

/**
 * A job that exhausted its retries.
 */
final class FailedJob extends Model
{
    protected string $table = 'failed_jobs';

    protected bool $timestamps = false;

    /** @var list<string> */
    protected array $fillable = ['id', 'queue', 'payload', 'exception', 'failed_at'];

    /** @var array<string, string> */
    protected array $casts = [
        'payload' => 'array',
        'failed_at' => 'int',
    ];
}
