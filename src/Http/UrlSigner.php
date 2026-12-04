<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Http;

use RuntimeException;

/**
 * HMAC-signed URLs, optionally with an expiry timestamp.
 *
 * The signature covers the URL exactly as it appears without the `signature`
 * parameter, including any existing query string and the `expires` value.
 */
final class UrlSigner
{
    public function __construct(private readonly string $key)
    {
    }

    public function sign(string $url, ?int $expiresAt = null): string
    {
        if ($expiresAt !== null) {
            $url = $this->append($url, 'expires', (string) $expiresAt);
        }

        return $this->append($url, 'signature', $this->signature($url));
    }

    public function signature(string $url): string
    {
        if ($this->key === '') {
            throw new RuntimeException('URL signing requires an application key.');
        }

        return hash_hmac('sha256', $url, $this->key);
    }

    public function validate(string $url): bool
    {
        $signature = $this->queryValue($url, 'signature');

        if ($signature === null || $signature === '') {
            return false;
        }

        $unsigned = $this->withoutQueryKeys($url, ['signature']);

        if (! hash_equals($this->signature($unsigned), $signature)) {
            return false;
        }

        $expires = $this->queryValue($url, 'expires');

        if ($expires !== null && (! is_numeric($expires) || (int) $expires < time())) {
            return false;
        }

        return true;
    }

    private function append(string $url, string $key, string $value): string
    {
        $separator = str_contains($url, '?') ? '&' : '?';

        return $url.$separator.rawurlencode($key).'='.rawurlencode($value);
    }

    private function queryValue(string $url, string $key): ?string
    {
        $query = parse_url($url, PHP_URL_QUERY);

        if (! is_string($query) || $query === '') {
            return null;
        }

        $parsed = [];
        parse_str($query, $parsed);

        $value = $parsed[$key] ?? null;

        return is_string($value) ? $value : null;
    }

    /**
     * @param list<string> $keys
     */
    private function withoutQueryKeys(string $url, array $keys): string
    {
        $position = strpos($url, '?');

        if ($position === false) {
            return $url;
        }

        $base = substr($url, 0, $position);
        $query = substr($url, $position + 1);
        $kept = [];

        foreach (explode('&', $query) as $pair) {
            if ($pair === '') {
                continue;
            }

            $name = explode('=', $pair, 2)[0];

            if (in_array(urldecode($name), $keys, true)) {
                continue;
            }

            $kept[] = $pair;
        }

        return $kept === [] ? $base : $base.'?'.implode('&', $kept);
    }
}
