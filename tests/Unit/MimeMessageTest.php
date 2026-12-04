<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Unit;

use Laravel\Brainfuck\Mail\Message;
use Laravel\Brainfuck\Mail\MimeMessage;
use PHPUnit\Framework\TestCase;

final class MimeMessageTest extends TestCase
{
    public function testTextMessagesRenderHeadersAndBody(): void
    {
        $message = (new Message())
            ->from('sender@example.com', 'Sender')
            ->to('recipient@example.com', 'Recipient')
            ->subject('Hello')
            ->text("Line one\nLine two");

        $mime = MimeMessage::render($message);

        self::assertStringContainsString("From: \"Sender\" <sender@example.com>\r\n", $mime);
        self::assertStringContainsString("To: \"Recipient\" <recipient@example.com>\r\n", $mime);
        self::assertStringContainsString("Subject: Hello\r\n", $mime);
        self::assertStringContainsString("Content-Type: text/plain; charset=UTF-8\r\n", $mime);
        self::assertStringContainsString("Content-Transfer-Encoding: quoted-printable\r\n", $mime);
        self::assertStringContainsString('Line one', $mime);
        self::assertStringContainsString('Line two', $mime);
    }

    public function testHtmlAndTextProduceAMultipartAlternative(): void
    {
        $message = (new Message())
            ->from('sender@example.com')
            ->to('recipient@example.com')
            ->subject('Two formats')
            ->html('<p>Hello <strong>tape</strong></p>')
            ->text('Hello tape');

        $mime = MimeMessage::render($message);

        self::assertStringContainsString('multipart/alternative; boundary="=_bf_', $mime);
        self::assertStringContainsString('Content-Type: text/plain; charset=UTF-8', $mime);
        self::assertStringContainsString('Content-Type: text/html; charset=UTF-8', $mime);
        self::assertStringContainsString('Hello tape', $mime);
        self::assertStringContainsString('Hello <strong>tape</strong>', $mime);
        self::assertMatchesRegularExpression('/--=_bf_[a-f0-9]+--\r\n$/', $mime);
    }

    public function testBccRecipientsAreNotRenderedAsAHeader(): void
    {
        $message = (new Message())
            ->from('sender@example.com')
            ->to('recipient@example.com')
            ->bcc('hidden@example.com')
            ->subject('Secret')
            ->text('Body');

        $mime = MimeMessage::render($message);

        self::assertStringNotContainsString('Bcc:', $mime);
        self::assertStringNotContainsString('hidden@example.com', $mime);
        self::assertContains('hidden@example.com', $message->recipients());
    }

    public function testCustomHeadersAndNonAsciiValuesAreEncoded(): void
    {
        $message = (new Message())
            ->from('sender@example.com', 'Ação')
            ->to('recipient@example.com')
            ->subject('Olá, tape!')
            ->header('X-Tape', 'eight cells')
            ->text('Body');

        $mime = MimeMessage::render($message);

        self::assertStringContainsString('X-Tape: eight cells', $mime);
        self::assertStringContainsString('Subject: =?UTF-8?B?'.base64_encode('Olá, tape!').'?=', $mime);
        self::assertStringContainsString('=?UTF-8?B?'.base64_encode('Ação').'?= <sender@example.com>', $mime);
    }

    public function testMessageIdAndDateArePresent(): void
    {
        $message = (new Message())
            ->from('sender@example.com')
            ->to('recipient@example.com')
            ->subject('Metadata')
            ->text('Body');

        $mime = MimeMessage::render($message);

        self::assertMatchesRegularExpression('/Message-ID: <[a-f0-9]{32}@[^>]+>/', $mime);
        self::assertMatchesRegularExpression('/Date: .+/', $mime);
        self::assertStringContainsString("MIME-Version: 1.0\r\n", $mime);
    }
}
