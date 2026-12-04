<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Comment;
use App\Models\User;
use Laravel\Brainfuck\Auth\Authenticatable;

/**
 * Only the person who wrote a comment may delete it.
 *
 * Guest comments written by the seeder have no user_id and belong to nobody,
 * so they cannot be deleted through the application.
 */
final class CommentPolicy
{
    public function delete(Authenticatable $user, Comment $comment): bool
    {
        if (! $user instanceof User) {
            return false;
        }

        $owner = $comment->getAttribute('user_id');

        return is_numeric($owner) && (int) $owner === (int) $user->getKey();
    }
}
