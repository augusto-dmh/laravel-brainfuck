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
use Laravel\Brainfuck\Notifications\DatabaseNotification;
use Laravel\Brainfuck\Notifications\Notification;
use Laravel\Brainfuck\Notifications\NotificationSender;
use Laravel\Brainfuck\Support\Facades\Facade;
use Laravel\Brainfuck\Support\Facades\Notification as NotificationFacade;
use PHPUnit\Framework\TestCase;

final class NotificationTest extends TestCase
{
    private string $basePath = '';

    private Application $app;

    protected function setUp(): void
    {
        $this->basePath = sys_get_temp_dir().'/bf-notifications-'.bin2hex(random_bytes(4));
        mkdir($this->basePath.'/config', 0777, true);
        mkdir($this->basePath.'/database', 0777, true);

        file_put_contents($this->basePath.'/config/app.php', <<<'PHP'
<?php

return [
    'name' => 'Notification Test',
    'env' => 'testing',
    'debug' => true,
    'url' => 'https://example.test',
    'key' => 'test-key',
];
PHP);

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
                'from' => ['address' => 'app@example.test', 'name' => 'Notification Test'],
                'mailers' => [
                    'array' => ['transport' => 'array'],
                ],
            ], true).";\n",
        );

        file_put_contents(
            $this->basePath.'/config/hashing.php',
            "<?php\n\nreturn ".var_export([
                'driver' => 'bcrypt',
                'bcrypt' => ['rounds' => 4],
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
    }

    protected function tearDown(): void
    {
        Model::setConnectionResolver(null);
        Facade::flush();
        Application::flush();

        $this->deleteDirectory($this->basePath);
    }

    public function testAMailNotificationIsDeliveredToTheUserEmail(): void
    {
        $user = $this->createUser('demo@example.test');

        $user->notify(new WelcomeNotification());

        $messages = $this->transport()->messages();
        self::assertCount(1, $messages);
        self::assertSame('demo@example.test', $messages[0]->recipients()[0]);
        self::assertSame('Welcome to the tape', $messages[0]->subjectLine());
        self::assertStringContainsString('Hello Test User', $messages[0]->htmlBody());
        self::assertSame(0, $user->notifications()->count());
    }

    public function testAMultiChannelNotificationIsMailedAndStored(): void
    {
        $user = $this->createUser('demo@example.test');

        $user->notify(new WelcomeNotification(['mail', 'database']));

        self::assertCount(1, $this->transport()->messages());
        self::assertSame(1, $user->notifications()->count());

        $stored = $user->notifications()->first();
        self::assertInstanceOf(DatabaseNotification::class, $stored);
        self::assertSame(WelcomeNotification::class, $stored->getAttribute('type'));
        self::assertSame(User::class, $stored->getAttribute('notifiable_type'));
        self::assertSame((string) $user->getKey(), $stored->getAttribute('notifiable_id'));
        self::assertSame(['message' => 'Welcome, Test User'], $stored->getAttribute('data'));
        self::assertFalse($stored->isRead());
        self::assertSame(1, $user->unreadNotificationCount());

        $stored->markAsRead();
        self::assertTrue($stored->isRead());
        self::assertSame(0, $user->unreadNotificationCount());
        self::assertSame(1, $user->notifications()->count());

        $stored->markAsUnread();
        self::assertFalse($stored->isRead());
        self::assertSame(1, $user->unreadNotificationCount());
    }

    public function testExplicitRecipientsWinOverRouting(): void
    {
        $notifiable = new RoutedNotifiable('fallback@example.test');
        $notification = new AddressedNotification();

        $this->sender()->send($notifiable, $notification);

        $messages = $this->transport()->messages();
        self::assertCount(1, $messages);
        self::assertSame(['explicit@example.test'], $messages[0]->recipients());
    }

    public function testRoutingAndPlainObjectsResolveTheRecipient(): void
    {
        $this->sender()->send(new RoutedNotifiable('fallback@example.test'), new WelcomeNotification());

        $messages = $this->transport()->messages();
        self::assertCount(1, $messages);
        self::assertSame('fallback@example.test', $messages[0]->recipients()[0]);
    }

    public function testMailChannelRejectsObjectsWithoutAnAddress(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->sender()->send(new UnroutableNotifiable(), new WelcomeNotification());
    }

    public function testUnknownAndCustomChannels(): void
    {
        $sender = $this->sender();

        $recorder = new RecordingChannel();
        $sender->extend('recording', $recorder);

        $notifiable = new RoutedNotifiable('fallback@example.test');
        $sender->send($notifiable, new RecordingNotification());

        self::assertSame(1, $recorder->count);
        self::assertSame($notifiable, $recorder->notifiable);
        self::assertSame([], $this->transport()->messages());

        $this->expectException(\InvalidArgumentException::class);
        $sender->channel('carrier-pigeon');
    }

    public function testTheFacadeSendsThroughTheContainer(): void
    {
        $user = $this->createUser('demo@example.test');

        NotificationFacade::send($user, new WelcomeNotification(['database']));

        self::assertSame(1, $user->notifications()->count());
        self::assertCount(0, $this->transport()->messages());
        self::assertSame(1, DatabaseNotification::unreadCount($user));
    }

    public function testTransactionRollsBackDatabaseNotifications(): void
    {
        $user = $this->createUser('demo@example.test');

        try {
            $this->app->db()->connection()->transaction(function () use ($user): void {
                $user->notify(new WelcomeNotification(['database']));

                throw new \RuntimeException('rollback');
            });
        } catch (\RuntimeException) {
            // Expected.
        }

        self::assertSame(0, $user->notifications()->count());
    }

    private function sender(): NotificationSender
    {
        $sender = $this->app->make(NotificationSender::class);
        self::assertInstanceOf(NotificationSender::class, $sender);

        return $sender;
    }

    private function transport(): ArrayTransport
    {
        $manager = $this->app->make(MailManager::class);
        self::assertInstanceOf(MailManager::class, $manager);

        $transport = $manager->mailer()->transport();
        self::assertInstanceOf(ArrayTransport::class, $transport);

        return $transport;
    }

    private function createUser(string $email): User
    {
        $hasher = $this->app->make(Hasher::class);
        self::assertInstanceOf(Hasher::class, $hasher);

        return User::create([
            'name' => 'Test User',
            'email' => $email,
            'password' => $hasher->make('password'),
        ]);
    }

    private function deleteDirectory(string $path): void
    {
        if (! is_dir($path)) {
            return;
        }

        $items = scandir($path) ?: [];

        foreach ($items as $item) {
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

final class WelcomeNotification extends Notification
{
    /** @param list<string> $channels */
    public function __construct(private readonly array $channels = ['mail'])
    {
    }

    public function via(object $notifiable): array
    {
        return $this->channels;
    }

    public function toMail(object $notifiable): Message
    {
        $name = method_exists($notifiable, 'getAttribute') ? (string) $notifiable->getAttribute('name') : 'there';

        return (new Message())
            ->subject('Welcome to the tape')
            ->html('<p>Hello '.htmlspecialchars($name, ENT_QUOTES).'</p>')
            ->text('Hello '.$name);
    }

    public function toDatabase(object $notifiable): array
    {
        $name = method_exists($notifiable, 'getAttribute') ? (string) $notifiable->getAttribute('name') : 'there';

        return ['message' => 'Welcome, '.$name];
    }
}

final class AddressedNotification extends Notification
{
    public function toMail(object $notifiable): Message
    {
        return (new Message())
            ->to('explicit@example.test')
            ->subject('Pinned')
            ->text('Pinned recipient.');
    }
}

final class RecordingNotification extends Notification
{
    public function via(object $notifiable): array
    {
        return ['recording'];
    }
}

final class RoutedNotifiable
{
    public function __construct(public string $email)
    {
    }

    public function routeNotificationForMail(Notification $notification): string
    {
        return $this->email;
    }
}

final class UnroutableNotifiable
{
    public function __construct(public string $name = 'Nobody')
    {
    }
}

final class RecordingChannel implements Channel
{
    public int $count = 0;

    public ?object $notifiable = null;

    public ?Notification $notification = null;

    public function send(object $notifiable, Notification $notification): void
    {
        $this->count++;
        $this->notifiable = $notifiable;
        $this->notification = $notification;
    }
}
