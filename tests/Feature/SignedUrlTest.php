<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Feature;

use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Http\Middleware\ValidateSignature;
use Laravel\Brainfuck\Http\Request;
use Laravel\Brainfuck\Http\Response;
use Laravel\Brainfuck\Http\UrlSigner;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class SignedUrlTest extends TestCase
{
    private string $basePath = '';

    protected function setUp(): void
    {
        $this->basePath = sys_get_temp_dir().'/bf-signed-'.bin2hex(random_bytes(4));
        mkdir($this->basePath.'/config', 0777, true);

        file_put_contents($this->basePath.'/config/app.php', <<<'PHP'
<?php

return [
    'name' => 'Signed URL Test',
    'env' => 'testing',
    'debug' => true,
    'url' => 'https://example.test',
    'key' => 'tape-key',
];
PHP);
    }

    protected function tearDown(): void
    {
        Application::flush();

        if ($this->basePath !== '') {
            $this->deleteDirectory($this->basePath);
        }
    }

    public function testSigningAppendsASignatureAndValidates(): void
    {
        $signer = new UrlSigner('secret');

        $signed = $signer->sign('https://example.test/verify/abc?email=a%40b.test');

        self::assertStringContainsString('email=a%40b.test', $signed);
        self::assertSame(1, preg_match('/[?&]signature=[a-f0-9]{64}$/', $signed));
        self::assertTrue($signer->validate($signed));
        self::assertFalse($signer->validate('https://example.test/verify/abc?email=a%40b.test'));
        self::assertFalse($signer->validate(str_replace('email=a%40b.test', 'email=c%40d.test', $signed)));
        self::assertFalse($signer->validate($signed.'&extra=1'));
        self::assertFalse($signer->validate(str_replace('signature=', 'signature=0', $signed)));
    }

    public function testExpiredOrFutureLinksAreRejected(): void
    {
        $signer = new UrlSigner('secret');

        $expired = $signer->sign('https://example.test/link', time() - 10);
        self::assertFalse($signer->validate($expired));

        $valid = $signer->sign('https://example.test/link', time() + 60);
        self::assertTrue($signer->validate($valid));

        $tampered = str_replace('expires=', 'expires=9', $valid);
        self::assertFalse($signer->validate($tampered));

        $malformed = $signer->sign('https://example.test/link');
        $malformed = str_replace('signature=', 'expires=soon&signature=', $malformed);
        self::assertFalse($signer->validate($malformed));
    }

    public function testSigningRequiresAKey(): void
    {
        $this->expectException(RuntimeException::class);

        (new UrlSigner(''))->sign('https://example.test/');
    }

    public function testRequestExposesTheQueryStringAndFullUrl(): void
    {
        $request = Request::create('GET', '/search?q=tapes&page=2');

        self::assertSame('/search', $request->path());
        self::assertSame('q=tapes&page=2', $request->queryString());
        self::assertSame('/search?q=tapes&page=2', $request->fullUrl());
        self::assertSame('/plain', Request::create('GET', '/plain')->fullUrl());
    }

    public function testMiddlewareAllowsSignedRequestsAndRejectsTheRest(): void
    {
        new Application($this->basePath);

        $signer = new UrlSigner('tape-key');
        $middleware = new ValidateSignature();

        $signed = $signer->sign('/download?file=tape.txt', time() + 60);
        $request = Request::create('GET', $signed);

        $response = $middleware->handle($request, static fn (Request $request): Response => Response::text('ok'));

        self::assertSame(200, $response->status());
        self::assertSame('ok', $response->body());

        $denied = $middleware->handle(
            Request::create('GET', '/download?file=tape.txt'),
            static fn (Request $request): Response => Response::text('ok'),
        );

        self::assertSame(403, $denied->status());
        self::assertStringContainsString('Invalid or expired signature', $denied->body());
        self::assertSame('text/html; charset=UTF-8', $denied->header('Content-Type'));

        $json = $middleware->handle(
            Request::create('GET', '/download?file=tape.txt', ['Accept' => 'application/json']),
            static fn (Request $request): Response => Response::text('ok'),
        );

        self::assertSame(403, $json->status());
        self::assertSame('application/json', $json->header('Content-Type'));
        self::assertStringContainsString('Invalid signature', $json->body());
    }

    public function testMiddlewareUsesTheConfiguredApplicationKey(): void
    {
        $app = new Application($this->basePath);
        $signer = $app->make(UrlSigner::class);

        self::assertInstanceOf(UrlSigner::class, $signer);

        $signed = $signer->sign('/secret');
        $response = (new ValidateSignature())->handle(
            Request::create('GET', $signed),
            static fn (Request $request): Response => Response::text('ok'),
        );

        self::assertSame(200, $response->status());
        self::assertFalse($signer->validate($signer->sign('/secret').'x'));
    }

    private function deleteDirectory(string $path): void
    {
        if (! is_dir($path)) {
            return;
        }

        $items = scandir($path) ?: [];

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $full = $path.'/'.$item;

            if (is_dir($full)) {
                $this->deleteDirectory($full);

                continue;
            }

            @unlink($full);
        }

        @rmdir($path);
    }
}
