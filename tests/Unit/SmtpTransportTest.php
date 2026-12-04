<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Unit;

use Laravel\Brainfuck\Mail\Message;
use Laravel\Brainfuck\Mail\Transports\SmtpTransport;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class SmtpTransportTest extends TestCase
{
    public function testSendsAMessageWithEnvelopeAndBody(): void
    {
        [$client, $server] = $this->session([
            "220 smtp.example.com ESMTP\r\n",
            "250-smtp.example.com\r\n",
            "250 8BITMIME\r\n",
            "250 2.1.0 Ok\r\n",
            "250 2.1.5 Ok\r\n",
            "250 2.1.5 Ok\r\n",
            "354 End data with <CR><LF>.<CR><LF>\r\n",
            "250 2.0.0 Ok: queued\r\n",
            "221 2.0.0 Bye\r\n",
        ]);

        $transport = new SmtpTransport(
            host: 'smtp.example.com',
            port: 587,
            hostname: 'tape.local',
            connector: static fn (): mixed => $client,
        );

        $transport->send($this->message());

        $sent = $this->finish($server);

        self::assertStringContainsString("EHLO tape.local\r\n", $sent);
        self::assertStringContainsString("MAIL FROM:<sender@example.com>\r\n", $sent);
        self::assertStringContainsString("RCPT TO:<one@example.com>\r\n", $sent);
        self::assertStringContainsString("RCPT TO:<two@example.com>\r\n", $sent);
        self::assertStringContainsString("DATA\r\n", $sent);
        self::assertStringContainsString('Subject: Tape cells', $sent);
        self::assertStringContainsString("QUIT\r\n", $sent);
        self::assertStringNotContainsString('AUTH', $sent);
    }

    public function testAuthenticatesWithAuthLogin(): void
    {
        [$client, $server] = $this->session([
            "220 smtp.example.com ESMTP\r\n",
            "250 smtp.example.com\r\n",
            "334 VXNlcm5hbWU6\r\n",
            "334 UGFzc3dvcmQ6\r\n",
            "235 2.7.0 Authentication successful\r\n",
            "250 2.1.0 Ok\r\n",
            "250 2.1.5 Ok\r\n",
            "250 2.1.5 Ok\r\n",
            "354 End data\r\n",
            "250 2.0.0 Ok: queued\r\n",
            "221 Bye\r\n",
        ]);

        $transport = new SmtpTransport(
            username: 'user',
            password: 'pass',
            hostname: 'tape.local',
            connector: static fn (): mixed => $client,
        );

        $transport->send($this->message());

        $sent = $this->finish($server);

        self::assertStringContainsString("AUTH LOGIN\r\n", $sent);
        self::assertStringContainsString(base64_encode('user')."\r\n", $sent);
        self::assertStringContainsString(base64_encode('pass')."\r\n", $sent);
    }

    public function testDotsAtTheStartOfALineAreStuffed(): void
    {
        [$client, $server] = $this->session([
            "220 smtp.example.com ESMTP\r\n",
            "250 smtp.example.com\r\n",
            "250 Ok\r\n",
            "250 Ok\r\n",
            "354 End data\r\n",
            "250 Queued\r\n",
            "221 Bye\r\n",
        ]);

        $transport = new SmtpTransport(
            hostname: 'tape.local',
            connector: static fn (): mixed => $client,
        );

        $transport->send(
            (new Message())
                ->from('sender@example.com')
                ->to('recipient@example.com')
                ->subject('Dots')
                ->text(".leading dot\nnormal line"),
        );

        $sent = $this->finish($server);

        self::assertStringContainsString("\r\n..leading dot\r\n", $sent);
    }

    public function testUnexpectedResponsesFailTheSend(): void
    {
        [$client, $server] = $this->session([
            "220 smtp.example.com ESMTP\r\n",
            "250 smtp.example.com\r\n",
            "550 5.1.1 Mailbox unavailable\r\n",
        ]);

        $transport = new SmtpTransport(
            hostname: 'tape.local',
            connector: static fn (): mixed => $client,
        );

        try {
            $transport->send($this->message());
            self::fail('The SMTP transport should have rejected the 550 response.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('MAIL FROM failed', $exception->getMessage());
            self::assertStringContainsString('550', $exception->getMessage());
        }

        $this->finish($server);
    }

    public function testAFailedQuitDoesNotFailAnAcceptedMessage(): void
    {
        [$client, $server] = $this->session([
            "220 smtp.example.com ESMTP\r\n",
            "250 smtp.example.com\r\n",
            "250 Ok\r\n",
            "250 Ok\r\n",
            "250 Ok\r\n",
            "354 End data\r\n",
            "250 Queued\r\n",
            "500 Unknown command\r\n",
        ]);

        $transport = new SmtpTransport(
            hostname: 'tape.local',
            connector: static fn (): mixed => $client,
        );

        $transport->send($this->message());

        self::assertStringContainsString("QUIT\r\n", $this->finish($server));
    }

    public function testConnectorMustReturnAStream(): void
    {
        $transport = new SmtpTransport(connector: static fn (): mixed => 'not-a-stream');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('did not return a stream');

        $transport->send($this->message());
    }

    /**
     * @param list<string> $responses
     * @return array{0: mixed, 1: mixed}
     */
    private function session(array $responses): array
    {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);

        self::assertIsArray($pair);
        self::assertCount(2, $pair);
        self::assertIsResource($pair[0]);
        self::assertIsResource($pair[1]);

        fwrite($pair[1], implode('', $responses));

        return [$pair[0], $pair[1]];
    }

    private function finish(mixed $server): string
    {
        self::assertIsResource($server);

        $sent = stream_get_contents($server);
        fclose($server);

        return is_string($sent) ? $sent : '';
    }

    private function message(): Message
    {
        return (new Message())
            ->from('sender@example.com', 'Sender')
            ->to('one@example.com')
            ->to('two@example.com')
            ->subject('Tape cells')
            ->text('Eight cells');
    }
}
