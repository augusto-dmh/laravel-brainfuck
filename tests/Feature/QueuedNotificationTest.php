<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Feature;

use App\Models\User;
use Laravel\Brainfuck\Database\Model;
use Laravel\Brainfuck\Database\Schema\Blueprint;
use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Hashing\Hasher;
use Laravel\Brainfuck\Mail\MailManager;
use Laravel\Brainfuck\Mail\Message;
use Laravel\Brainfuck\Mail\Transports\ArrayTransport;
use Laravel\Brainfuck\Notifications\Channel;
use Laravel\Brainfuck\Notifications\Notification;
use Laravel\Brainfuck\Notifications\NotificationSender;
use Laravel\Brainfuck\Notifications\Queueable;
use Laravel\Brainfuck\Notifications\SendQueuedNotifications;
use Laravel\Brainfuck\Notifications\ShouldQueue;
use Laravel\Brainfuck\Queue\FailedJobRepository;
use Laravel\Brainfuck\Queue\JobPayload;
use Laravel\Brainfuck\Queue\QueueManager;
use Laravel\Brainfuck\Queue\Worker;
use Laravel\Brainfuck\Support\Facades\Facade;
use LogicException;
use PHPUnit\Framework\TestCase;

final class QueuedNotificationTest extends TestCase
{
    private string $basePath = '';

    private string $failureLog = '';

    private Application $app;

    protected function setUp(): void
    {
        $this->basePath = sys_get_temp_dir().'/bf-queued-notifications-'.bin2hex(random_bytes(4));
        $this->failureLog = $this->basePath.'/failures.log';
        mkdir($this->basePath.'/config', 0777, true);
        mkdir($this->basePath.'/database', 0777, true);

        file_put_contents(
            $this->basePath.'/config/app.php',
            "<?php\n\nreturn ".var_export([
                'name' => 'Queued Notifications',
                'env' => 'testing',
                'debug' => true,
                'url' => 'https://example.test',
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
                'from' => ['address' => 'app@example.test', 'name' => 'Queued Notifications'],
                'mailers' => ['array' => ['transport' => 'array']],
            ], true).";\n",
        );

        file_put_contents(
            $this->basePath.'/config/hashing.php',
            "<?php\n\nreturn ".var_export([
                'driver' => 'bcrypt',
                'bcrypt' => ['rounds' => 4],
            ], true).";\n",
        );

        file_put_contents(
            $this->basePath.'/config/queue.php',
            "<?php\n\nreturn ".var_export([
                'default' => 'database',
                'connections' => [
                    'sync' => ['driver' => 'sync'],
                    'database' => ['driver' => 'database', 'table' => 'jobs', 'retry_after' => 90],
                ],
            ], true).";\n",
        );

        file_put_contents(
            $this->basePath.'/config/cache.php',
            "<?php\n\nreturn ".var_export([
                'default' => 'array',
                'stores' => ['array' => ['driver' => 'array']],
                'prefix' => '',
            ], true).";\n",
        );

        $this->app = new Application($this->basePath);

        $this->app->db()->schema()->create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('remember_token')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamps();
        });

        $this->app->db()->schema()->create('notifications', function (Blueprint $table): void {
            $table->string('id', 36);
            $table->primary('id');
            $table->string('type');
            $table->string('notifiable_type');
            $table->string('notifiable_id');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['notifiable_type', 'notifiable_id']);
        });

        $this->app->db()->schema()->create('jobs', function (Blueprint $table): void {
            $table->string('id', 36);
            $table->primary('id');
            $table->string('queue')->index();
            $table->text('payload');
            $table->integer('attempts')->default(0);
            $table->integer('available_at');
            $table->integer('reserved_at')->nullable();
            $table->integer('created_at');
            $table->index(['queue', 'available_at']);
        });

        $this->app->db()->schema()->create('failed_jobs', function (Blueprint $table): void {
            $table->string('id', 36);
            $table->primary('id');
            $table->string('queue')->index();
            $table->text('payload');
            $table->text('exception');
            $table->integer('failed_at')->index();
        });
    }

    protected function tearDown(): void
    {
        Model::setConnectionResolver(null);
        Facade::flush();
        Application::flush();

        $this->deleteDirectory($this->basePath);
    }

    public function testAQueuedNotificationIsPushedAndThenDeliveredByTheWorker(): void
    {
        $user = $this->createUser('queued@example.test');
        $manager = $this->manager();

        $user->notify(new QueuedWelcomeNotification());

        self::assertCount(0, $this->transport()->messages());
        self::assertSame(0, $user->notifications()->count());
        self::assertSame(1, $manager->size());

        $row = $this->app->db()->table('jobs')->first();
        self::assertIsArray($row);
        $payload = json_decode((string) $row['payload'], true);
        self::assertIsArray($payload);
        self::assertSame(SendQueuedNotifications::class, $payload['displayName']);

        $worker = new Worker($manager, new FailedJobRepository());

        self::assertSame(1, $worker->work(maxJobs: 1, stopWhenEmpty: true));
        self::assertSame(0, $manager->size());

        $messages = $this->transport()->messages();
        self::assertCount(1, $messages);
        self::assertSame('queued@example.test', $messages[0]->recipients()[0]);
        self::assertSame('Queued welcome to the tape', $messages[0]->subjectLine());
        self::assertStringContainsString('Hello Queued User', $messages[0]->htmlBody());

        self::assertSame(1, $user->notifications()->count());
        self::assertSame(1, $user->unreadNotificationCount());
    }

    public function testQueuedNotificationsHonourTheDelayQueueNameAndTimeout(): void
    {
        $user = $this->createUser('later@example.test');
        $manager = $this->manager();

        $notification = (new QueuedWelcomeNotification())->delay(30)->onQueue('notifications')->timeout(5);
        $user->notify($notification);

        self::assertSame(1, $manager->size('notifications'));
        self::assertSame(0, $manager->size());
        self::assertNull($manager->pop('notifications'), 'A delayed notification must wait.');

        $payload = JobPayload::make(new SendQueuedNotifications($user, $notification));
        self::assertSame(5, $payload['timeout']);
        self::assertSame(3, $payload['maxTries']);

        $this->app->db()->table('jobs')->update(['available_at' => time() - 1]);

        $worker = new Worker($manager, new FailedJobRepository());
        self::assertSame(1, $worker->work('notifications', maxJobs: 1, stopWhenEmpty: true));
        self::assertSame(1, $user->notifications()->count());
    }

    public function testAFailingQueuedNotificationIsRetriedThenFailsAndRunsItsHook(): void
    {
        $user = $this->createUser('failing@example.test');
        $manager = $this->manager();

        $sender = $this->sender();
        $sender->extend('exploding', new ExplodingChannel('The channel exploded.'));

        $notification = (new ExplodingNotification($this->failureLog))->tries(2);

        $payload = JobPayload::make(new SendQueuedNotifications($user, $notification));
        self::assertSame(2, $payload['maxTries']);

        $user->notify($notification);

        $worker = new Worker($manager, new FailedJobRepository());

        self::assertSame(1, $worker->work(maxJobs: 1, stopWhenEmpty: true));
        self::assertSame(1, $manager->size(), 'The first failure should release the job for a retry.');
        self::assertSame(0, $manager->failed()->count());

        $this->app->db()->table('jobs')->update(['available_at' => time() - 1]);

        self::assertSame(1, $worker->work(maxJobs: 1, stopWhenEmpty: true));
        self::assertSame(0, $manager->size());
        self::assertSame(1, $manager->failed()->count());
        self::assertStringContainsString(
            'failed: The channel exploded.',
            (string) file_get_contents($this->failureLog),
        );
    }

    public function testNotifyNowBypassesTheQueue(): void
    {
        $user = $this->createUser('now@example.test');

        $user->notifyNow(new QueuedWelcomeNotification());

        self::assertSame(0, $this->manager()->size());
        self::assertCount(1, $this->transport()->messages());
        self::assertSame(1, $user->notifications()->count());
    }

    public function testQueuedNotificationsRequireAQueueManager(): void
    {
        $user = $this->createUser('noqueue@example.test');
        $mail = $this->app->make(MailManager::class);
        self::assertInstanceOf(MailManager::class, $mail);

        $sender = new NotificationSender($mail);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Queued notifications require a queue manager.');

        $sender->send($user, new QueuedWelcomeNotification());
    }

    private function manager(): QueueManager
    {
        $manager = $this->app->make(QueueManager::class);
        self::assertInstanceOf(QueueManager::class, $manager);

        return $manager;
    }

    private function sender(): NotificationSender
    {
        $sender = $this->app->make(NotificationSender::class);
        self::assertInstanceOf(NotificationSender::class, $sender);

        return $sender;
    }

    private function transport(): ArrayTransport
    {
        $mail = $this->app->make(MailManager::class);
        self::assertInstanceOf(MailManager::class, $mail);

        $transport = $mail->mailer()->transport();
        self::assertInstanceOf(ArrayTransport::class, $transport);

        return $transport;
    }

    private function createUser(string $email): User
    {
        $hasher = $this->app->make(Hasher::class);
        self::assertInstanceOf(Hasher::class, $hasher);

        return User::create([
            'name' => 'Queued User',
            'email' => $email,
            'password' => $hasher->make('password'),
        ]);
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

final class QueuedWelcomeNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): Message
    {
        $name = method_exists($notifiable, 'getAttribute')
            ? (string) $notifiable->getAttribute('name')
            : 'there';

        return (new Message())
            ->subject('Queued welcome to the tape')
            ->html('<p>Hello '.htmlspecialchars($name, ENT_QUOTES).'</p>')
            ->text('Hello '.$name);
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        return ['message' => 'Queued welcome'];
    }
}

final class ExplodingNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly string $log)
    {
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['exploding'];
    }

    public function failed(object $notifiable, \Throwable $exception): void
    {
        file_put_contents($this->log, 'failed: '.$exception->getMessage(), FILE_APPEND);
    }
}

final class ExplodingChannel implements Channel
{
    public function __construct(private readonly string $message)
    {
    }

    public function send(object $notifiable, Notification $notification): void
    {
        throw new \RuntimeException($this->message);
    }
}
