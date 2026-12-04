<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Testing;

use Laravel\Brainfuck\Http\Response;
use PHPUnit\Framework\Assert;

/**
 * A response wrapper with the assertions a feature test needs.
 */
final class TestResponse
{
    public function __construct(private readonly Response $response)
    {
    }

    public function response(): Response
    {
        return $this->response;
    }

    public function status(): int
    {
        return $this->response->status();
    }

    public function body(): string
    {
        return $this->response->body();
    }

    /**
     * @return array<string, string>
     */
    public function headers(): array
    {
        return $this->response->headers();
    }

    public function header(string $name): ?string
    {
        return $this->response->header($name);
    }

    public function json(): mixed
    {
        return json_decode($this->response->body(), true);
    }

    public function assertStatus(int $status): self
    {
        Assert::assertSame($status, $this->status(), 'Unexpected HTTP status. Body: '.$this->body());

        return $this;
    }

    public function assertOk(): self
    {
        return $this->assertStatus(200);
    }

    public function assertSee(string $text): self
    {
        Assert::assertStringContainsString($text, $this->body());

        return $this;
    }

    public function assertDontSee(string $text): self
    {
        Assert::assertStringNotContainsString($text, $this->body());

        return $this;
    }

    public function assertHeader(string $name, ?string $value = null): self
    {
        $actual = $this->header($name);
        Assert::assertNotNull($actual, "The response has no [{$name}] header.");

        if ($value !== null) {
            Assert::assertSame($value, $actual);
        }

        return $this;
    }

    public function assertRedirect(?string $location = null): self
    {
        $this->assertStatus(302);

        if ($location !== null) {
            Assert::assertSame($location, $this->header('Location'));
        }

        return $this;
    }

    public function assertJsonPath(string $path, mixed $expected): self
    {
        $value = $this->json();

        foreach (explode('.', $path) as $segment) {
            if (! is_array($value) || ! array_key_exists($segment, $value)) {
                Assert::fail("The JSON path [{$path}] does not exist in: ".$this->body());
            }

            $value = $value[$segment];
        }

        Assert::assertSame($expected, $value);

        return $this;
    }
}
