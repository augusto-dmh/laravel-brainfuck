<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Feature;

use InvalidArgumentException;
use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Http\Client\Client;
use Laravel\Brainfuck\Http\Client\ClientResponse;
use Laravel\Brainfuck\Http\Client\ConnectionException;
use Laravel\Brainfuck\Http\Client\PendingRequest;
use Laravel\Brainfuck\Http\Client\RequestException;
use Laravel\Brainfuck\Http\Client\Transport;
use Laravel\Brainfuck\Support\Facades\Facade;
use Laravel\Brainfuck\Support\Facades\Http;
use PHPUnit\Framework\TestCase;

final class HttpClientTest extends TestCase
{
    private string $basePath = '';

    protected function setUp(): void
    {
        $this->basePath = sys_get_temp_dir().'/bf-http-client-'.bin2hex(random_bytes(4));
        mkdir($this->basePath.'/config', 0777, true);

        file_put_contents($this->basePath.'/config/app.php', <<<'PHP'
<?php

return [
    'name' => 'HTTP Client Test',
    'env' => 'testing',
    'debug' => true,
    'url' => 'https://example.test',
];
PHP);

        file_put_contents($this->basePath.'/config/http.php', <<<'PHP'
<?php

return [
    'timeout' => 7,
];
PHP);
    }

    protected function tearDown(): void
    {
        Facade::flush();
        Application::flush();

        $this->deleteDirectory($this->basePath);
    }

    public function testRequestsAreBuiltFromTheBaseUrlAndDefaults(): void
    {
        $transport = new FakeTransport();
        $client = (new Client($transport))->baseUrl('https://api.example.test/')->withHeaders(['X-App' => 'tape']);

        $response = $client->get('users')->withToken('secret')->withHeader('Accept', 'application/json')->send();

        self::assertSame(200, $response->status());
        self::assertCount(1, $transport->requests);

        $request = $transport->requests[0];
        self::assertSame('GET', $request['method']);
        self::assertSame('https://api.example.test/users', $request['url']);
        self::assertSame('tape', $request['headers']['X-App']);
        self::assertSame('Bearer secret', $request['headers']['Authorization']);
        self::assertSame('application/json', $request['headers']['Accept']);
        self::assertSame('', $request['body']);

        self::assertSame('https://example.test', (new Client($transport))->baseUrl('https://example.test')->get()->url());
        self::assertSame('https://other.test/path', (new Client($transport))->baseUrl('https://base.test')->get('https://other.test/path')->url());
    }

    public function testJsonAndFormBodiesAreEncoded(): void
    {
        $transport = new FakeTransport();
        $client = new Client($transport);

        $client->post('https://example.test/json')->asJson(['name' => 'Tape', 'count' => 2])->send();
        $client->put('https://example.test/form')->asForm(['name' => 'Tape', 'count' => 2])->send();

        self::assertSame('{"name":"Tape","count":2}', $transport->requests[0]['body']);
        self::assertSame('application/json', $transport->requests[0]['headers']['Content-Type']);
        self::assertSame('name=Tape&count=2', $transport->requests[1]['body']);
        self::assertSame('application/x-www-form-urlencoded', $transport->requests[1]['headers']['Content-Type']);
    }

    public function testResponsesExposeStatusHeadersAndJson(): void
    {
        $transport = new FakeTransport();
        $transport->push(201, ['content-type' => ['application/json'], 'x-trace' => ['abc']], '{"id":7,"name":"Tape"}');

        $response = (new Client($transport))->post('https://example.test/users')->send();

        self::assertSame(201, $response->status());
        self::assertSame('{"id":7,"name":"Tape"}', $response->body());
        self::assertSame('application/json', $response->header('Content-Type'));
        self::assertSame('abc', $response->header('x-trace'));
        self::assertNull($response->header('missing'));
        self::assertSame(['id' => 7, 'name' => 'Tape'], $response->json());
        self::assertTrue($response->successful());
        self::assertFalse($response->ok());
        self::assertFalse($response->failed());
        self::assertFalse($response->clientError());
        self::assertFalse($response->serverError());
        self::assertFalse($response->redirect());
    }

    public function testFailureHelpersAndThrow(): void
    {
        $transport = new FakeTransport();
        $transport->push(302, ['location' => ['/elsewhere']], '');
        $transport->push(404, [], 'missing');
        $transport->push(500, [], 'boom');

        $client = new Client($transport);

        $redirect = $client->get('https://example.test/old')->send();
        self::assertTrue($redirect->redirect());
        self::assertSame('/elsewhere', $redirect->header('Location'));

        $missing = $client->get('https://example.test/missing')->send();
        self::assertTrue($missing->clientError());
        self::assertFalse($missing->failed());

        try {
            $missing->throw();
            self::fail('Expected a request exception.');
        } catch (RequestException $exception) {
            self::assertSame(404, $exception->getCode());
            self::assertSame($missing, $exception->response());
        }

        $boom = $client->get('https://example.test/boom')->send();
        self::assertTrue($boom->serverError());
        self::assertTrue($boom->failed());

        try {
            $boom->throw();
            self::fail('Expected a request exception.');
        } catch (RequestException $exception) {
            self::assertSame(500, $exception->getCode());
            self::assertSame($boom, $exception->response());
        }
    }

    public function testInvalidJsonIsRejected(): void
    {
        $transport = new FakeTransport();
        $transport->push(200, [], 'not json');

        $this->expectException(InvalidArgumentException::class);

        (new Client($transport))->get('https://example.test')->send()->json();
    }

    public function testRequestsRetryServerErrorsAndConnectionFailures(): void
    {
        $transport = new FakeTransport();
        $transport->push(500, [], 'first');
        $transport->push(502, [], 'second');
        $transport->push(200, [], 'third');

        $response = (new Client($transport))->get('https://example.test')->retry(2)->send();

        self::assertSame(200, $response->status());
        self::assertCount(3, $transport->requests);

        $transport = new FakeTransport();
        $transport->failNext(2);
        $transport->push(200, [], 'recovered');

        $response = (new Client($transport))->get('https://example.test')->retry(2, 0)->send();
        self::assertSame(200, $response->status());
        self::assertCount(3, $transport->requests);

        $transport = new FakeTransport();
        $transport->failNext(1);
        $this->expectException(ConnectionException::class);
        (new Client($transport))->get('https://example.test')->retry(0)->send();
    }

    public function testRetryCannotBeNegative(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Client(new FakeTransport()))->get('https://example.test')->retry(-1);
    }

    public function testTimeoutAndRedirectOptionsReachTheTransport(): void
    {
        $transport = new FakeTransport();

        (new Client($transport))
            ->get('https://example.test')
            ->timeout(3)
            ->maxRedirects(0)
            ->send();

        self::assertSame(3, $transport->requests[0]['options']['timeout']);
        self::assertSame(0, $transport->requests[0]['options']['max_redirects']);
    }

    public function testFacadeAndHelperResolveTheConfiguredClient(): void
    {
        new Application($this->basePath);

        $client = app()->make(Client::class);
        self::assertInstanceOf(Client::class, $client);
        self::assertSame($client, http());

        $facadeClient = Http::baseUrl('https://example.test');
        self::assertInstanceOf(Client::class, $facadeClient);
        self::assertInstanceOf(PendingRequest::class, Http::get('/health'));
    }

    public function testAllVerbsAreAvailable(): void
    {
        $transport = new FakeTransport();
        $client = new Client($transport);

        foreach (['get', 'post', 'put', 'patch', 'delete', 'head'] as $verb) {
            $client->{$verb}('https://example.test/'.$verb)->send();
        }

        self::assertSame(
            ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD'],
            array_column($transport->requests, 'method'),
        );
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

final class FakeTransport implements Transport
{
    /** @var list<array{method: string, url: string, headers: array<string, string>, body: string, options: array<string, mixed>}> */
    public array $requests = [];

    /** @var list<array{status: int, headers: array<string, list<string>>, body: string}> */
    private array $responses = [];

    private int $failures = 0;

    public function push(int $status, array $headers = [], string $body = ''): void
    {
        $normalized = [];

        foreach ($headers as $name => $values) {
            $normalized[strtolower($name)] = array_values($values);
        }

        $this->responses[] = ['status' => $status, 'headers' => $normalized, 'body' => $body];
    }

    public function failNext(int $count): void
    {
        $this->failures = $count;
    }

    public function send(string $method, string $url, array $headers, string $body, array $options = []): array
    {
        $this->requests[] = [
            'method' => $method,
            'url' => $url,
            'headers' => $headers,
            'body' => $body,
            'options' => $options,
        ];

        if ($this->failures > 0) {
            $this->failures--;

            throw new ConnectionException('Simulated connection failure.');
        }

        $response = array_shift($this->responses);

        return $response ?? ['status' => 200, 'headers' => [], 'body' => ''];
    }
}
