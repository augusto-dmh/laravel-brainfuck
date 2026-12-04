<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Feature;

use App\Models\User;
use Laravel\Brainfuck\Auth\Passwords\DatabaseTokenRepository;
use Laravel\Brainfuck\Auth\Passwords\PasswordBroker;
use Laravel\Brainfuck\Auth\Passwords\PasswordBrokerManager;
use Laravel\Brainfuck\Auth\Verification\EmailVerificationManager;
use Laravel\Brainfuck\Auth\Verification\EmailVerifier;
use Laravel\Brainfuck\Database\Model;
use Laravel\Brainfuck\Database\Schema\Blueprint;
use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Hashing\Hasher;
use Laravel\Brainfuck\Mail\MailManager;
use Laravel\Brainfuck\Mail\Transports\ArrayTransport;
use Laravel\Brainfuck\Support\Env;
use Laravel\Brainfuck\Support\Facades\EmailVerification;
use Laravel\Brainfuck\Support\Facades\Facade;
use Laravel\Brainfuck\Support\Facades\Password;
use PHPUnit\Framework\TestCase;

final class PasswordResetTest extends TestCase
{
    private string $basePath = '';

    private Application $app;

    protected function setUp(): void
    {
        $this->basePath = sys_get_temp_dir().'/bf-reset-'.bin2hex(random_bytes(4));
        mkdir($this->basePath.'/config', 0777, true);
        mkdir($this->basePath.'/database', 0777, true);

        file_put_contents($this->basePath.'/config/app.php', <<<'PHP'
<?php

return [
    'name' => 'Reset Test',
    'env' => 'testing',
    'debug' => true,
    'url' => 'https://example.test',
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
            $this->basePath.'/config/auth.php',
            "<?php\n\nreturn ".var_export([
                'defaults' => ['guard' => 'web', 'passwords' => 'users', 'provider' => 'users'],
                'guards' => [
                    'web' => ['driver' => 'session', 'provider' => 'users'],
                ],
                'providers' => [
                    'users' => ['driver' => 'eloquent', 'model' => User::class],
                ],
                'passwords' => [
                    'users' => [
                        'provider' => 'users',
                        'table' => 'password_reset_tokens',
                        'expire' => 60,
                        'throttle' => 60,
                    ],
                ],
                'verification' => [
                    'provider' => 'users',
                    'table' => 'email_verification_tokens',
                    'expire' => 1440,
                ],
                'remember' => 576000,
            ], true).";\n",
        );

        file_put_contents(
            $this->basePath.'/config/mail.php',
            "<?php\n\nreturn ".var_export([
                'default' => 'array',
                'from' => ['address' => 'app@example.test', 'name' => 'Reset Test'],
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

        foreach (['password_reset_tokens', 'email_verification_tokens'] as $name) {
            $this->app->db()->schema()->create($name, function (Blueprint $table): void {
                $table->string('email')->unique();
                $table->string('token');
                $table->integer('created_at');
            });
        }
    }

    protected function tearDown(): void
    {
        Model::setConnectionResolver(null);
        Facade::flush();
        Application::flush();
        Env::reset();

        if ($this->basePath !== '') {
            $this->deleteDirectory($this->basePath);
        }
    }

    public function testTokensAreHashedStoredAndSingleUse(): void
    {
        $repository = $this->tokens();

        self::assertFalse($repository->recentlyCreated('demo@example.test'));

        $token = $repository->create('demo@example.test');
        self::assertSame(64, strlen($token));
        self::assertTrue($repository->recentlyCreated('demo@example.test'));
        self::assertTrue($repository->exists('demo@example.test', $token));
        self::assertFalse($repository->exists('demo@example.test', str_repeat('0', 64)));

        $row = $this->app->db()->table('password_reset_tokens')->where('email', 'demo@example.test')->first();
        self::assertNotNull($row);
        self::assertSame(hash('sha256', $token), $row['token'] ?? null);
        self::assertNotSame($token, $row['token'] ?? null);

        $repository->delete('demo@example.test');
        self::assertFalse($repository->exists('demo@example.test', $token));

        $repository->create('expired@example.test');
        $repository->purge(time() + 10);
        self::assertSame(0, $this->app->db()->table('password_reset_tokens')->count());
    }

    public function testTokensExpireWithTheClock(): void
    {
        $now = 1000;
        $repository = new DatabaseTokenRepository(
            $this->app->db()->connection(),
            'password_reset_tokens',
            60,
            0,
            static function () use (&$now): int {
                return $now;
            },
        );

        $token = $repository->create('demo@example.test');
        self::assertTrue($repository->exists('demo@example.test', $token));

        $now = 1000 + 3600 + 1;
        self::assertFalse($repository->exists('demo@example.test', $token));
        self::assertSame(0, $this->app->db()->table('password_reset_tokens')->count());
    }

    public function testBrokerSendsAResetLinkMail(): void
    {
        $this->createUser('demo@example.test');

        $status = $this->broker()->sendResetLink(['email' => 'demo@example.test']);

        self::assertSame(PasswordBroker::RESET_LINK_SENT, $status);

        $messages = $this->transport()->messages();
        self::assertCount(1, $messages);
        self::assertSame('demo@example.test', $messages[0]->recipients()[0]);
        self::assertSame('Reset your password', $messages[0]->subjectLine());

        $html = $messages[0]->htmlBody();
        self::assertSame(1, preg_match('#https://example\.test/reset-password/([a-f0-9]{64})\?email=demo%40example\.test#', $html, $matches));
        $token = $matches[1];

        self::assertTrue($this->tokens()->exists('demo@example.test', $token));
    }

    public function testBrokerRejectsUnknownUsersAndThrottlesRepeatedLinks(): void
    {
        $broker = $this->broker();

        self::assertSame(PasswordBroker::RESET_LINK_FAILED, $broker->sendResetLink(['email' => 'missing@example.test']));
        self::assertSame(PasswordBroker::RESET_LINK_FAILED, $broker->sendResetLink(['email' => '']));
        self::assertSame([], $this->transport()->messages());

        $this->createUser('demo@example.test');
        self::assertSame(PasswordBroker::RESET_LINK_SENT, $broker->sendResetLink(['email' => 'demo@example.test']));
        self::assertSame(PasswordBroker::RESET_THROTTLED, $broker->sendResetLink(['email' => 'demo@example.test']));
        self::assertCount(1, $this->transport()->messages());
    }

    public function testBrokerResetsThePasswordThroughTheCallback(): void
    {
        $user = $this->createUser('demo@example.test', 'old-password');
        $token = $this->tokens()->create('demo@example.test');

        $status = $this->broker()->reset(
            [
                'email' => 'demo@example.test',
                'token' => $token,
                'password' => 'new-password',
            ],
            static function (User $user, string $password): void {
                $hasher = app(Hasher::class);
                self::assertInstanceOf(Hasher::class, $hasher);
                $user->setAttribute('password', $hasher->make($password));
                $user->save();
            },
        );

        self::assertSame(PasswordBroker::PASSWORD_RESET, $status);
        self::assertFalse($this->tokens()->exists('demo@example.test', $token));

        $fresh = User::find($user->getKey());
        self::assertInstanceOf(User::class, $fresh);

        $hasher = $this->app->make(Hasher::class);
        self::assertInstanceOf(Hasher::class, $hasher);
        self::assertTrue($hasher->check('new-password', $fresh->getAuthPassword()));
        self::assertFalse($hasher->check('old-password', $fresh->getAuthPassword()));

        self::assertSame(
            PasswordBroker::INVALID_TOKEN,
            $this->broker()->reset(
                ['email' => 'demo@example.test', 'token' => $token, 'password' => 'another'],
                static function (): void {},
            ),
        );
    }

    public function testBrokerRejectsMalformedResetPayloads(): void
    {
        $broker = $this->broker();

        self::assertSame(PasswordBroker::INVALID_TOKEN, $broker->reset([], static function (): void {}));
        self::assertSame(
            PasswordBroker::INVALID_TOKEN,
            $broker->reset(['email' => 'demo@example.test', 'token' => str_repeat('0', 64), 'password' => 'x'], static function (): void {}),
        );
    }

    public function testEmailVerificationMarksTheUserAndConsumesTheToken(): void
    {
        $user = $this->createUser('verify@example.test');
        self::assertFalse($user->hasVerifiedEmail());

        $verifier = $this->verifier();
        $verifier->send($user);

        $messages = $this->transport()->messages();
        self::assertCount(1, $messages);
        self::assertSame('Verify your email address', $messages[0]->subjectLine());

        $html = $messages[0]->htmlBody();
        self::assertSame(1, preg_match('#https://example\.test/email/verify/([a-f0-9]{64})\?email=verify%40example\.test#', $html, $matches));
        $token = $matches[1];

        self::assertTrue($verifier->verify('verify@example.test', $token));
        self::assertFalse($verifier->verify('verify@example.test', $token));
        self::assertFalse($verifier->verify('verify@example.test', str_repeat('0', 64)));

        $fresh = User::find($user->getKey());
        self::assertInstanceOf(User::class, $fresh);
        self::assertTrue($fresh->hasVerifiedEmail());
        self::assertNotNull($fresh->email_verified_at);
    }

    public function testEmailVerificationDoesNotMailVerifiedUsers(): void
    {
        $user = $this->createUser('verified@example.test');
        $user->markEmailAsVerified();

        $this->verifier()->send($user);

        self::assertSame([], $this->transport()->messages());
    }

    public function testFacadesResolveTheManagers(): void
    {
        $broker = Password::broker();
        self::assertInstanceOf(PasswordBroker::class, $broker);

        $manager = Password::application()->make(PasswordBrokerManager::class);
        self::assertInstanceOf(PasswordBrokerManager::class, $manager);
        self::assertSame('users', $manager->defaultBroker());

        $verifier = EmailVerification::verifier();
        self::assertInstanceOf(EmailVerifier::class, $verifier);
        self::assertInstanceOf(EmailVerificationManager::class, EmailVerification::application()->make(EmailVerificationManager::class));
    }

    private function tokens(): DatabaseTokenRepository
    {
        return new DatabaseTokenRepository($this->app->db()->connection(), 'password_reset_tokens', 60, 60);
    }

    private function broker(): PasswordBroker
    {
        $manager = $this->app->make(PasswordBrokerManager::class);
        self::assertInstanceOf(PasswordBrokerManager::class, $manager);

        return $manager->broker();
    }

    private function verifier(): EmailVerifier
    {
        $manager = $this->app->make(EmailVerificationManager::class);
        self::assertInstanceOf(EmailVerificationManager::class, $manager);

        return $manager->verifier();
    }

    private function transport(): ArrayTransport
    {
        $manager = $this->app->make(MailManager::class);
        self::assertInstanceOf(MailManager::class, $manager);

        $transport = $manager->mailer()->transport();
        self::assertInstanceOf(ArrayTransport::class, $transport);

        return $transport;
    }

    private function createUser(string $email, string $password = 'password'): User
    {
        $hasher = $this->app->make(Hasher::class);
        self::assertInstanceOf(Hasher::class, $hasher);

        return User::create([
            'name' => 'Test User',
            'email' => $email,
            'password' => $hasher->make($password),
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
