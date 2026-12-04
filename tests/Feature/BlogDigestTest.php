<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Feature;

use App\Models\Post;
use Laravel\Brainfuck\Console\Application as ConsoleApplication;
use Laravel\Brainfuck\Database\Migrations\Migrator;
use Laravel\Brainfuck\Database\Model;
use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Mail\MailManager;
use Laravel\Brainfuck\Mail\Transports\ArrayTransport;
use Laravel\Brainfuck\Schedule\CommandEvent;
use Laravel\Brainfuck\Schedule\Schedule;
use Laravel\Brainfuck\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;

final class BlogDigestTest extends TestCase
{
    private string $basePath = '';

    private Application $app;

    protected function setUp(): void
    {
        $this->basePath = sys_get_temp_dir().'/bf-digest-'.bin2hex(random_bytes(4));
        mkdir($this->basePath.'/config', 0777, true);
        mkdir($this->basePath.'/database', 0777, true);

        file_put_contents(
            $this->basePath.'/config/app.php',
            "<?php\n\nreturn ".var_export([
                'name' => 'Digest Test',
                'env' => 'testing',
                'debug' => true,
                'url' => 'https://tape.test',
                'key' => 'test-key',
            ], true).";\n",
        );

        file_put_contents(
            $this->basePath.'/config/database.php',
            "<?php\n\nreturn ".var_export([
                'default' => 'sqlite',
                'connections' => [
                    'sqlite' => ['driver' => 'sqlite', 'database' => $this->basePath.'/database/database.sqlite'],
                ],
            ], true).";\n",
        );

        file_put_contents(
            $this->basePath.'/config/mail.php',
            "<?php\n\nreturn ".var_export([
                'default' => 'array',
                'from' => ['address' => 'digest@example.test', 'name' => 'Digest Test'],
                'digest' => ['address' => 'reader@example.test', 'days' => 7, 'limit' => 5],
                'mailers' => ['array' => ['transport' => 'array']],
            ], true).";\n",
        );

        $this->app = new Application($this->basePath);

        (new Migrator(
            $this->app->db()->connection(),
            dirname(__DIR__, 2).'/database/migrations',
        ))->migrate();

        Post::create([
            'title' => 'A recent post about tapes',
            'body' => 'Recent body.',
            'published_at' => date('Y-m-d H:i:s', time() - 86400),
        ]);
        Post::create([
            'title' => 'Another recent post',
            'body' => 'Another body.',
            'published_at' => date('Y-m-d H:i:s', time() - (2 * 86400)),
        ]);
        Post::create([
            'title' => 'An ancient post',
            'body' => 'Old body.',
            'published_at' => date('Y-m-d H:i:s', time() - (30 * 86400)),
        ]);
    }

    protected function tearDown(): void
    {
        Model::setConnectionResolver(null);
        Facade::flush();
        Application::flush();

        $this->deleteDirectory($this->basePath);
    }

    public function testTheDigestMailsTheRecentPosts(): void
    {
        [$code, $output, $error] = $this->runCli(['blog:digest']);

        self::assertSame(0, $code);
        self::assertSame('', $error);
        self::assertStringContainsString('Digested 2 post(s) to reader@example.test.', $output);

        $messages = $this->transport()->messages();
        self::assertCount(1, $messages);
        self::assertSame(['reader@example.test'], $messages[0]->recipients());
        self::assertSame('The tape digest: 2 post(s)', $messages[0]->subjectLine());
        self::assertStringContainsString('A recent post about tapes', $messages[0]->textBody());
        self::assertStringContainsString('Another recent post', $messages[0]->textBody());
        self::assertStringNotContainsString('An ancient post', $messages[0]->textBody());
    }

    public function testAnEmptyDigestSendsNoMail(): void
    {
        Post::query()->update(['published_at' => date('Y-m-d H:i:s', time() - (90 * 86400))]);

        [$code, $output] = $this->runCli(['blog:digest']);

        self::assertSame(0, $code);
        self::assertStringContainsString('The digest is empty.', $output);
        self::assertCount(0, $this->transport()->messages());
    }

    public function testTheDigestIsScheduledDaily(): void
    {
        $schedule = require dirname(__DIR__, 2).'/app/schedule.php';
        self::assertInstanceOf(Schedule::class, $schedule);

        $digest = null;

        foreach ($schedule->events() as $event) {
            if ($event instanceof CommandEvent && $event->command() === 'blog:digest') {
                $digest = $event;
            }
        }

        self::assertNotNull($digest);
        self::assertSame('0 0 * * *', $digest->expressionString());
        self::assertNotNull($digest->lockName());
        self::assertStringContainsString('digest', strtolower($digest->summary()));

        [$code, $output] = $this->runCli(['schedule:list']);
        self::assertSame(0, $code);
        self::assertStringContainsString('Mail a digest of the last week of posts', $output);
        self::assertStringContainsString('0 0 * * *', $output);
    }

    public function testHelpListsApplicationCommands(): void
    {
        [$code, $output] = $this->runCli(['help']);

        self::assertSame(0, $code);
        self::assertStringContainsString('Application commands:', $output);
        self::assertStringContainsString('blog:digest', $output);
    }

    /**
     * @param  list<string>  $arguments
     * @return array{0: int, 1: string, 2: string}
     */
    private function runCli(array $arguments): array
    {
        $stdout = fopen('php://memory', 'r+');
        $stderr = fopen('php://memory', 'r+');

        self::assertIsResource($stdout);
        self::assertIsResource($stderr);

        $application = new ConsoleApplication(dirname(__DIR__, 2));
        $exitCode = $application->run(['brainfuck', ...$arguments], $stdout, $stderr);

        rewind($stdout);
        rewind($stderr);

        $out = stream_get_contents($stdout);
        $err = stream_get_contents($stderr);

        self::assertIsString($out);
        self::assertIsString($err);

        return [$exitCode, $out, $err];
    }

    private function transport(): ArrayTransport
    {
        $mail = $this->app->make(MailManager::class);
        self::assertInstanceOf(MailManager::class, $mail);

        $transport = $mail->mailer()->transport();
        self::assertInstanceOf(ArrayTransport::class, $transport);

        return $transport;
    }

    private function deleteDirectory(string $path): void
    {
        if (! is_dir($path)) {
            return;
        }

        foreach (scandir($path) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $full = $path.'/'.$item;

            if (is_dir($full)) {
                $this->deleteDirectory($full);

                continue;
            }

            @unlink($full);
        }

        @rmdir($path);
    }
}
