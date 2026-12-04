<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Support\Facades;

use Laravel\Brainfuck\Mail\MailManager;

/**
 * @method static \Laravel\Brainfuck\Mail\Mailer mailer(string|null $name = null)
 * @method static string defaultMailer()
 * @method static void forgetMailer(string|null $name = null)
 * @method static string|null fromAddress()
 * @method static string|null fromName()
 * @method static \Laravel\Brainfuck\Mail\PendingMail to(string $address, string|null $name = null)
 * @method static \Laravel\Brainfuck\Mail\PendingMail cc(string $address, string|null $name = null)
 * @method static \Laravel\Brainfuck\Mail\PendingMail bcc(string $address, string|null $name = null)
 * @method static void send(\Laravel\Brainfuck\Mail\Mailable $mailable)
 * @method static void sendMessage(\Laravel\Brainfuck\Mail\Message $message)
 */
final class Mail extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return MailManager::class;
    }
}
