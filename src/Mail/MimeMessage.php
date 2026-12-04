<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Mail;

/**
 * Renders a Message into a MIME document with headers and an alternative body.
 */
final class MimeMessage
{
    public static function render(Message $message): string
    {
        $message->assertSendable();

        $eol = "\r\n";
        $headers = [
            'From: '.self::address($message->fromAddress() ?? '', $message->fromName()),
        ];

        if ($message->toRecipients() !== []) {
            $headers[] = 'To: '.self::addresses($message->toRecipients());
        }

        if ($message->ccRecipients() !== []) {
            $headers[] = 'Cc: '.self::addresses($message->ccRecipients());
        }

        $headers[] = 'Subject: '.self::encodeHeader($message->subjectLine());
        $headers[] = 'Date: '.date(DATE_RFC2822);
        $headers[] = 'Message-ID: <'.bin2hex(random_bytes(16)).'@'.self::host().'>';

        foreach ($message->headers() as $name => $value) {
            $headers[] = $name.': '.$value;
        }

        $headers[] = 'MIME-Version: 1.0';

        $html = $message->htmlBody();
        $text = $message->textBody();

        if ($html !== '' && $text !== '') {
            $boundary = '=_bf_'.bin2hex(random_bytes(12));
            $headers[] = 'Content-Type: multipart/alternative; boundary="'.$boundary.'"';

            $body = '--'.$boundary.$eol
                .'Content-Type: text/plain; charset=UTF-8'.$eol
                .'Content-Transfer-Encoding: quoted-printable'.$eol
                .$eol
                .self::body($text).$eol
                .'--'.$boundary.$eol
                .'Content-Type: text/html; charset=UTF-8'.$eol
                .'Content-Transfer-Encoding: quoted-printable'.$eol
                .$eol
                .self::body($html).$eol
                .'--'.$boundary.'--'.$eol;

            return implode($eol, $headers).$eol.$eol.$body;
        }

        if ($html !== '') {
            $headers[] = 'Content-Type: text/html; charset=UTF-8';
            $headers[] = 'Content-Transfer-Encoding: quoted-printable';
            $body = self::body($html);
        } else {
            $headers[] = 'Content-Type: text/plain; charset=UTF-8';
            $headers[] = 'Content-Transfer-Encoding: quoted-printable';
            $body = self::body($text);
        }

        return implode($eol, $headers).$eol.$eol.$body;
    }

    private static function body(string $value): string
    {
        $value = str_replace(["\r\n", "\r"], "\n", $value);

        return quoted_printable_encode(str_replace("\n", "\r\n", $value));
    }

    /**
     * @param array<string, string|null> $addresses
     */
    private static function addresses(array $addresses): string
    {
        $rendered = [];

        foreach ($addresses as $address => $name) {
            $rendered[] = self::address($address, $name);
        }

        return implode(', ', $rendered);
    }

    private static function address(string $address, ?string $name): string
    {
        if ($name === null || $name === '') {
            return '<'.$address.'>';
        }

        if (preg_match('/^[\x20-\x7E]*$/', $name) === 1) {
            return '"'.addcslashes($name, '"\\').'" <'.$address.'>';
        }

        return '=?UTF-8?B?'.base64_encode($name).'?= <'.$address.'>';
    }

    private static function encodeHeader(string $value): string
    {
        if (preg_match('/^[\x20-\x7E]*$/', $value) === 1) {
            return $value;
        }

        return '=?UTF-8?B?'.base64_encode($value).'?=';
    }

    private static function host(): string
    {
        $host = gethostname();

        if (! is_string($host) || $host === '' || ! preg_match('/^[A-Za-z0-9.-]+$/', $host)) {
            return 'localhost';
        }

        return $host;
    }
}
