<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Feature;

use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Mail\Mailable;
use Laravel\Brainfuck\Mail\MailManager;
use Laravel\Brainfuck\Mail\Transports\ArrayTransport;
use Laravel\Brainfuck\Mail\Transports\LogTransport;
use Laravel\Brainfuck\Mail\Transports\SmtpTransport;
use Laravel\Brainfuck\Support\Env;
use Laravel\Brainfuck\Support\Facades\Facade;
use Laravel\Brainfuck\Support\Facades\Mail;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MailManagerTest extends TestCase
{
    private string $basePath = '';

    protected function setUp(): void
    {
        $this->basePath = sys_get_temp_dir().'/bf-mail-app-'.bin2hex(random_bytes(4));
        mkdir($this->basePath.'/config', 0777, true);
        mkdir($this->basePath.'/storage/logs', 0777, true);

        file_put_contents(
            $this->basePath.'/config/mail.php',
            "<?php\n\nreturn ".var_export([
                'default' => 'array',
                'from' => [
                    'address' => 'app@example.com',
                    'name' => 'Brainfuck App',
                ],
                'mailers' => [
                    'array' => ['transport' => 'array'],
                    'log' => [
                        'transport' => 'log',
                        'path' => $this->basePath.'/storage/logs/mail.log',
                    ],
                    'smtp' => [
                        'transport' => 'smtp',
                        'host' => 'smtp.example.com',
                        'port' => 2525,
                        'username' => 'user',
                        'password' => 'pass',
                        'encryption' => 'tls',
                        'timeout' => 5,
                        'hostname' => 'tape.local',
                    ],
                    'broken' => ['transport' => 'pigeon'],
                ],
            ], true).";\n",
        );

        new Application($this->basePath);
    }

    protected function tearDown(): void
    {
        Facade::flush();
        Application::flush();
        Env::reset();

        if ($this->basePath !== '') {
            $this->deleteDirectory($this->basePath);
        }
    }

    public function testDefaultMailerAndPendingRecipients(): void
    {
        Mail::to('one@example.com', 'One')
            ->cc('cc@example.com')
            ->bcc('bcc@example.com')
            ->send($this->welcome());

        $transport = $this->arrayTransport();

        self::assertCount(1, $transport->messages());
        $message = $transport->messages()[0];

        self::assertSame('app@example.com', $message->fromAddress());
        self::assertSame('Brainfuck App', $message->fromName());
        self::assertSame('Welcome to the tape', $message->subjectLine());
        self::assertSame(['direct@example.com' => null, 'one@example.com' => 'One'], $message->toRecipients());
        self::assertSame(['cc@example.com' => null], $message->ccRecipients());
        self::assertSame(['bcc@example.com' => null], $message->bccRecipients());
    }

    public function testDirectSendUsesTheMailableRecipients(): void
    {
        Mail::send($this->welcome());

        $message = $this->arrayTransport()->messages()[0];

        self::assertSame(['direct@example.com' => null], $message->toRecipients());
    }

    public function testMailablesCanBeRenderedRepeatedlyWithoutDuplicates(): void
    {
        $mailable = $this->welcome();

        $first = $mailable->render();
        $second = $mailable->render();

        self::assertSame(['direct@example.com' => null], $first->toRecipients());
        self::assertSame($first->toRecipients(), $second->toRecipients());
        self::assertSame($first->subjectLine(), $second->subjectLine());
    }

    public function testLogMailerWritesTheMimeDocumentToItsFile(): void
    {
        Mail::mailer('log')
            ->to('recipient@example.com')
            ->send($this->welcome());

        $path = $this->basePath.'/storage/logs/mail.log';

        self::assertFileExists($path);
        $contents = (string) file_get_contents($path);

        self::assertStringContainsString('Mail sent', $contents);
        self::assertStringContainsString('Subject: Welcome to the tape', $contents);
        self::assertStringContainsString('Welcome to the tape', $contents);
        self::assertStringContainsString('recipient@example.com', $contents);
    }

    public function testNamedMailersResolveTheirTransports(): void
    {
        $manager = $this->manager();

        self::assertInstanceOf(ArrayTransport::class, $manager->mailer('array')->transport());
        self::assertInstanceOf(LogTransport::class, $manager->mailer('log')->transport());
        self::assertInstanceOf(SmtpTransport::class, $manager->mailer('smtp')->transport());

        self::assertSame('array', $manager->defaultMailer());
        self::assertSame('app@example.com', $manager->fromAddress());
        self::assertSame('Brainfuck App', $manager->fromName());
    }

    public function testMailersAreReusedAndCanBeForgotten(): void
    {
        $manager = $this->manager();

        $first = $manager->mailer('array');
        self::assertSame($first, $manager->mailer('array'));

        $manager->forgetMailer('array');

        self::assertNotSame($first, $manager->mailer('array'));
    }

    public function testUnknownMailerAndTransportAreRejected(): void
    {
        $manager = $this->manager();

        try {
            $manager->mailer('missing');
            self::fail('An unknown mailer should be rejected.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('not configured', $exception->getMessage());
        }

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Unsupported mail transport [pigeon]');
        $manager->mailer('broken');
    }

    private function manager(): MailManager
    {
        $manager = Mail::application()->make(MailManager::class);
        self::assertInstanceOf(MailManager::class, $manager);

        return $manager;
    }

    private function arrayTransport(): ArrayTransport
    {
        $transport = $this->manager()->mailer('array')->transport();
        self::assertInstanceOf(ArrayTransport::class, $transport);

        return $transport;
    }

    private function welcome(): Mailable
    {
        return new class extends Mailable {
            protected function build(): void
            {
                $this->subject('Welcome to the tape')
                    ->html('<h1>Welcome</h1>')
                    ->text('Welcome')
                    ->to('direct@example.com');
            }
        };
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
