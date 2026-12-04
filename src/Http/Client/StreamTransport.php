<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Http\Client;

use RuntimeException;

/**
 * The default transport: PHP's HTTP stream wrapper.
 *
 * It supports every method, follows redirects, reports error responses as
 * normal responses and verifies TLS peers by default.
 */
final class StreamTransport implements Transport
{
    public function __construct(
        private readonly int $timeout = 30,
        private readonly bool $verifyTls = true,
    ) {
    }

    public function send(string $method, string $url, array $headers, string $body, array $options = []): array
    {
        $headerLines = [];

        foreach ($headers as $name => $value) {
            $headerLines[] = $name.': '.$value;
        }

        if (! isset($headers['Connection'])) {
            $headerLines[] = 'Connection: close';
        }

        $timeout = isset($options['timeout']) ? (int) $options['timeout'] : $this->timeout;
        $maxRedirects = isset($options['max_redirects']) ? (int) $options['max_redirects'] : 5;

        $context = stream_context_create([
            'http' => [
                'method' => $method,
                'header' => implode("\r\n", $headerLines),
                'content' => $body,
                'ignore_errors' => true,
                'follow_location' => $maxRedirects > 0 ? 1 : 0,
                'max_redirects' => $maxRedirects,
                'timeout' => $timeout,
                'protocol_version' => 1.1,
            ],
            'ssl' => [
                'verify_peer' => $this->verifyTls,
                'verify_peer_name' => $this->verifyTls,
            ],
        ]);

        $responseBody = @file_get_contents($url, false, $context);
        $responseHeaders = $http_response_header;

        if ($responseBody === false && $responseHeaders === []) {
            $error = error_get_last();

            throw new ConnectionException(
                'Unable to connect to ['.$url.']'.($error === null ? '.' : ': '.$error['message']),
            );
        }

        [$status, $parsedHeaders] = self::parseHeaders($responseHeaders);

        if ($status === 0) {
            throw new RuntimeException('The HTTP response from ['.$url.'] had no status line.');
        }

        return [
            'status' => $status,
            'headers' => $parsedHeaders,
            'body' => $responseBody === false ? '' : $responseBody,
        ];
    }

    /**
     * @param  list<string>  $lines
     * @return array{0: int, 1: array<string, list<string>>}
     */
    private static function parseHeaders(array $lines): array
    {
        $status = 0;
        $headers = [];

        foreach ($lines as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#i', $line, $matches) === 1) {
                $status = (int) $matches[1];
                $headers = [];

                continue;
            }

            $position = strpos($line, ':');

            if ($position === false) {
                continue;
            }

            $name = strtolower(trim(substr($line, 0, $position)));
            $value = trim(substr($line, $position + 1));

            if ($name !== '') {
                $headers[$name][] = $value;
            }
        }

        return [$status, $headers];
    }
}
