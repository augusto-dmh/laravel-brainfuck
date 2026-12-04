<?php

declare(strict_types=1);

namespace App\Notifications;

use Laravel\Brainfuck\Mail\Message;
use Laravel\Brainfuck\Notifications\Notification;
use Laravel\Brainfuck\Notifications\Queueable;
use Laravel\Brainfuck\Notifications\ShouldQueue;

/**
 * Tells a post's author that someone commented, by mail and in the database.
 */
final class CommentPosted extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly int $postId,
        private readonly string $postTitle,
        private readonly string $commentAuthor,
        private readonly string $commentBody,
    ) {
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): Message
    {
        $title = htmlspecialchars($this->postTitle, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $author = htmlspecialchars($this->commentAuthor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $body = nl2br(htmlspecialchars($this->commentBody, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
        $url = htmlspecialchars(rtrim((string) config('app.url', 'http://localhost'), '/').'/blog/'.$this->postId, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return (new Message())
            ->subject('New comment on '.$this->postTitle)
            ->html('<p><strong>'.$author.'</strong> commented on <a href="'.$url.'">'.$title.'</a>:</p><blockquote>'.$body.'</blockquote>')
            ->text($this->commentAuthor." commented on \"".$this->postTitle."\":\n\n".$this->commentBody);
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        return [
            'post_id' => $this->postId,
            'post_title' => $this->postTitle,
            'comment_author' => $this->commentAuthor,
            'comment_body' => $this->commentBody,
        ];
    }
}
