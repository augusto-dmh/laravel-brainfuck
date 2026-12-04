<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Unit;

use InvalidArgumentException;
use Laravel\Brainfuck\Mail\Message;
use PHPUnit\Framework\TestCase;

final class MailMessageTest extends TestCase
{
    public function testFluentSettersCloneTheMessage(): void
    {
        $base = (new Message())->from('sender@example.com', 'Sender');

        $first = $base->to('one@example.com', 'One');
        $second = $base->to('two@example.com', 'Two');

        self::assertSame(['one@example.com' => 'One'], $first->toRecipients());
        self::assertSame(['two@example.com' => 'Two'], $second->toRecipients());
        self::assertSame([], $base->toRecipients());

        $withSubject = $base->subject('Hello');
        self::assertSame('Hello', $withSubject->subjectLine());
        self::assertSame('', $base->subjectLine());
    }

    public function testRecipientsMergeToCcAndBccWithoutDuplicates(): void
    {
        $message = (new Message())
            ->to('one@example.com')
            ->cc('two@example.com')
            ->bcc('three@example.com')
            ->cc('one@example.com');

        self::assertSame(['one@example.com', 'two@example.com', 'three@example.com'], $message->recipients());
    }

    public function testSendableRequiresFromRecipientSubjectAndBody(): void
    {
        $message = new Message();

        foreach ([
            static fn (Message $m): Message => $m->from('sender@example.com'),
            static fn (Message $m): Message => $m->subject('Subject'),
            static fn (Message $m): Message => $m->html('<p>Body</p>'),
        ] as $step) {
            $message = $step($message);
        }

        try {
            $message->assertSendable();
            self::fail('A message without a recipient should not be sendable.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('recipient', $exception->getMessage());
        }

        $message = $message->to('recipient@example.com');
        $message->assertSendable();

        self::assertTrue($message->hasFrom());
        self::assertSame('sender@example.com', $message->fromAddress());
    }

    public function testInvalidAddressesAndHeaderInjectionAreRejected(): void
    {
        $message = new Message();

        foreach ([
            static fn (): Message => $message->to('not-an-address'),
            static fn (): Message => $message->from('sender@example.com', "Name\r\nBcc: evil@example.com"),
            static fn (): Message => $message->subject("Hello\r\nBcc: evil@example.com"),
            static fn (): Message => $message->header('Bad Name', 'value'),
            static fn (): Message => $message->header('X-Custom', "value\ninjected"),
        ] as $callback) {
            try {
                $callback();
                self::fail('An invalid mail value should have been rejected.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }
}
