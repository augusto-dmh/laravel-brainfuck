<?php

declare(strict_types=1);

use App\Events\NotePublished;
use Laravel\Brainfuck\Events\EventDispatcher;

// Listeners are registered once per application boot. Closures stay here; a
// listener class name would be resolved through the container when dispatched.
return static function (EventDispatcher $events): void {
    $events->listen(NotePublished::class, static function (NotePublished $note): void {
        file_put_contents(
            storage_path('logs/events.log'),
            'note '.$note->id.': '.$note->body.PHP_EOL,
            FILE_APPEND | LOCK_EX,
        );
    });
};
