<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Mail\Transports;

use Closure;
use RuntimeException;
use Laravel\Brainfuck\Mail\Message;
use Laravel\Brainfuck\Mail\MimeMessage;
use Laravel\Brainfuck\Mail\Transport;

/**
 * A real SMTP client: greeting, EHLO, optional STARTTLS, optional AUTH LOGIN,
 * envelope commands and DATA with dot-stuffing.
 */
final class SmtpTransport implements Transport
{
    /** @var (Closure(): mixed)|null */
    private readonly ?Closure $connector;

    private readonly string $hostname;

    /**
     * @param (Closure(): mixed)|null $connector
     */
    public function __construct(
        private readonly string $host = '127.0.0.1',
        private readonly int $port = 25,
        private readonly ?string $username = null,
        private readonly ?string $password = null,
        private readonly ?string $encryption = null,
        private readonly int $timeout = 10,
        ?string $hostname = null,
        ?Closure $connector = null,
    ) {
        $this->connector = $connector;
        $this->hostname = $hostname !== null && $hostname !== '' ? $hostname : 'localhost';
    }

    public function send(Message $message): void
    {
        $message->assertSendable();

        $stream = $this->connect();

        try {
            $this->expect($stream, [220], 'greeting');
            $this->command($stream, 'EHLO '.$this->hostname, [250], 'EHLO');

            if ($this->encryption === 'tls' || $this->encryption === 'starttls') {
                $this->command($stream, 'STARTTLS', [220], 'STARTTLS');

                if (! is_resource($stream) || @stream_socket_enable_crypto($stream, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) !== true) {
                    throw new RuntimeException('Unable to start TLS on the SMTP connection.');
                }

                $this->command($stream, 'EHLO '.$this->hostname, [250], 'EHLO after STARTTLS');
            }

            if ($this->username !== null) {
                $this->command($stream, 'AUTH LOGIN', [334], 'AUTH LOGIN');
                $this->command($stream, base64_encode($this->username), [334], 'AUTH username');
                $this->command($stream, base64_encode($this->password ?? ''), [235], 'AUTH password');
            }

            $this->command($stream, 'MAIL FROM:<'.$message->fromAddress().'>', [250], 'MAIL FROM');

            foreach ($message->recipients() as $recipient) {
                $this->command($stream, 'RCPT TO:<'.$recipient.'>', [250, 251], 'RCPT TO');
            }

            $this->command($stream, 'DATA', [354], 'DATA');
            $this->write($stream, $this->prepareBody($message)."\r\n.\r\n");
            $this->expect($stream, [250], 'message body');

            try {
                $this->command($stream, 'QUIT', [221], 'QUIT');
            } catch (RuntimeException) {
                // The message was already accepted; a failed QUIT must not fail the send.
            }
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    private function prepareBody(Message $message): string
    {
        $body = MimeMessage::render($message);
        $body = str_replace(["\r\n", "\r"], "\n", $body);
        $body = str_replace("\n", "\r\n", $body);

        $stuffed = preg_replace('/^\./m', '..', $body);

        return $stuffed ?? $body;
    }

    private function connect(): mixed
    {
        if ($this->connector !== null) {
            $stream = ($this->connector)();

            if (! is_resource($stream)) {
                throw new RuntimeException('The SMTP connector did not return a stream.');
            }

            return $stream;
        }

        $scheme = $this->encryption === 'ssl' ? 'ssl' : 'tcp';
        $errno = 0;
        $errstr = '';
        $stream = @stream_socket_client(
            $scheme.'://'.$this->host.':'.$this->port,
            $errno,
            $errstr,
            $this->timeout,
        );

        if ($stream === false) {
            throw new RuntimeException("Unable to connect to SMTP server [{$this->host}:{$this->port}]: {$errstr}");
        }

        stream_set_timeout($stream, $this->timeout);

        return $stream;
    }

    /**
     * @param array<int, int> $codes
     */
    private function command(mixed $stream, string $command, array $codes, string $stage): string
    {
        $this->write($stream, $command."\r\n");

        return $this->expect($stream, $codes, $stage);
    }

    /**
     * @param array<int, int> $codes
     */
    private function expect(mixed $stream, array $codes, string $stage): string
    {
        if (! is_resource($stream)) {
            throw new RuntimeException('The SMTP connection is not open.');
        }

        $response = '';

        while (($line = fgets($stream, 515)) !== false) {
            $response .= $line;

            if (strlen($line) < 4 || $line[3] !== '-') {
                break;
            }
        }

        if ($response === '') {
            throw new RuntimeException("The SMTP server closed the connection during {$stage}.");
        }

        $code = (int) substr($response, 0, 3);

        if (! in_array($code, $codes, true)) {
            throw new RuntimeException("SMTP {$stage} failed: ".trim($response));
        }

        return $response;
    }

    private function write(mixed $stream, string $data): void
    {
        if (! is_resource($stream)) {
            throw new RuntimeException('The SMTP connection is not open.');
        }

        while ($data !== '') {
            $written = @fwrite($stream, $data);

            if ($written === false || $written === 0) {
                throw new RuntimeException('Unable to write to the SMTP connection.');
            }

            $data = substr($data, $written);
        }
    }
}
