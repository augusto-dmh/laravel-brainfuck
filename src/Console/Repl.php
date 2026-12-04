<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Console;

use Laravel\Brainfuck\Machine;
use Throwable;

/**
 * A line-based Brainfuck REPL.
 *
 * The loop reads from a stream and writes to a stream, so it is testable with
 * memory streams and usable with STDIN in the CLI.
 */
final class Repl
{
    private const HELP = <<<'HELP'
Commands:
  :help   Show this help
  :quit   Leave the REPL (aliases: :q, exit)
Anything else is compiled as a Brainfuck program and its output is printed.
HELP;

    /**
     * @param  resource  $input
     * @param  resource  $output
     */
    public function run($input, $output): int
    {
        fwrite($output, 'Brainfuck REPL. :help for help, :quit to leave.'.PHP_EOL);

        while (($line = fgets($input)) !== false) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            if (in_array($line, [':quit', ':q', 'exit'], true)) {
                fwrite($output, 'Bye.'.PHP_EOL);

                return 0;
            }

            if ($line === ':help') {
                fwrite($output, self::HELP.PHP_EOL);

                continue;
            }

            try {
                $result = (new Machine())->run($line);
                fwrite($output, $result === '' ? '(no output)'.PHP_EOL : $result.PHP_EOL);
            } catch (Throwable $exception) {
                fwrite($output, 'Error: '.$exception->getMessage().PHP_EOL);
            }
        }

        return 0;
    }
}
