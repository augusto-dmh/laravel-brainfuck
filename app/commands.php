<?php

declare(strict_types=1);

use App\Console\BlogDigestCommand;

/*
 * Application commands are dispatched by the console kernel after the
 * framework's built-in commands. Each entry maps a command name to a callable
 * that receives the arguments, stdout and stderr, and returns an exit code.
 */
return [
    'blog:digest' => static function (array $args, $out, $err): int {
        return (new BlogDigestCommand())->run($args, $out, $err);
    },
];
