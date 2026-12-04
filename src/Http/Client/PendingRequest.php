<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Http\Client;

use InvalidArgumentException;

/**
 * A fluent, single HTTP request.
 */
final class PendingRequest
{
    /** @var array<string, string> */
    private array $headers = [];

    /** @var array<string, mixed> */
    private array $options = [];

    private string $body = '';

    private int $retryTimes = 0;

    private int $retrySleep = 0;

    public function __construct(
        private readonly Transport $transport,
        private readonly string $method,
        private readonly string $url,
    ) {
    }

    /**
     * @param  array<string, string>  $headers
     */
    public function withHeaders(array $headers): self
    {
        foreach ($headers as $name => $value) {
            $this->withHeader($name, $value);
        }

        return $this;
    }

    public function withHeader(string $name, string $value): self
    {
        $this->headers[$name] = $value;

        return $this;
    }

    public function withToken(string $token): self
    {
        return $this->withHeader('Authorization', 'Bearer '.$token);
    }

    public function withBasicAuth(string $username, string $password): self
    {
        return $this->withHeader('Authorization', 'Basic '.base64_encode($username.':'.$password));
    }

    public function withBody(string $body, string $contentType = 'text/plain'): self
    {
        $this->body = $body;

        return $this->withHeader('Content-Type', $contentType);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function asJson(array $payload): self
    {
        $this->body = json_encode($payload, JSON_THROW_ON_ERROR);

        return $this->withHeader('Content-Type', 'application/json')
            ->withHeader('Accept', 'application/json');
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function asForm(array $payload): self
    {
        $this->body = http_build_query($payload);

        return $this->withHeader('Content-Type', 'application/x-www-form-urlencoded');
    }

    public function timeout(int $seconds): self
    {
        $this->options['timeout'] = $seconds;

        return $this;
    }

    public function maxRedirects(int $count): self
    {
        $this->options['max_redirects'] = $count;

        return $this;
    }

    public function retry(int $times, int $sleepMilliseconds = 0): self
    {
        if ($times < 0) {
            throw new InvalidArgumentException('Retry count cannot be negative.');
        }

        $this->retryTimes = $times;
        $this->retrySleep = max(0, $sleepMilliseconds);

        return $this;
    }

    public function send(): ClientResponse
    {
        $attempt = 0;

        while (true) {
            try {
                $raw = $this->transport->send($this->method, $this->url, $this->headers, $this->body, $this->options);
                $response = new ClientResponse($raw['status'], $raw['headers'], $raw['body']);

                if ($response->failed() && $attempt < $this->retryTimes) {
                    $attempt++;
                    $this->sleep();

                    continue;
                }

                return $response;
            } catch (ConnectionException $exception) {
                if ($attempt >= $this->retryTimes) {
                    throw $exception;
                }

                $attempt++;
                $this->sleep();
            }
        }
    }

    public function get(): ClientResponse
    {
        return $this->send();
    }

    public function post(): ClientResponse
    {
        return $this->send();
    }

    public function put(): ClientResponse
    {
        return $this->send();
    }

    public function patch(): ClientResponse
    {
        return $this->send();
    }

    public function delete(): ClientResponse
    {
        return $this->send();
    }

    public function head(): ClientResponse
    {
        return $this->send();
    }

    public function url(): string
    {
        return $this->url;
    }

    public function method(): string
    {
        return $this->method;
    }

    /**
     * @return array<string, string>
     */
    public function headers(): array
    {
        return $this->headers;
    }

    private function sleep(): void
    {
        if ($this->retrySleep > 0) {
            usleep($this->retrySleep * 1000);
        }
    }
}
