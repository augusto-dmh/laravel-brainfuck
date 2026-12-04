<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Unit;

use Laravel\Brainfuck\Http\Request;
use Laravel\Brainfuck\Session\FileHandler;
use Laravel\Brainfuck\Session\Manager;
use Laravel\Brainfuck\Session\Store;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class SessionTest extends TestCase
{
    private string $path = '';

    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir().'/bf-sessions-'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->path.'/*') ?: [] as $file) {
            @unlink($file);
        }

        @rmdir($this->path);
    }

    public function testStoreReadsWritesAndForgetsAttributes(): void
    {
        $store = new Store(Manager::generateId());

        self::assertSame('fallback', $store->get('missing', 'fallback'));
        self::assertFalse($store->has('name'));

        $store->put('name', 'Augusto');
        $store->put(['role' => 'admin', 'meta.lang' => 'pt-BR']);

        self::assertTrue($store->has('name'));
        self::assertSame('Augusto', $store->get('name'));
        self::assertSame('pt-BR', $store->get('meta.lang'));

        self::assertSame('Augusto', $store->pull('name'));
        self::assertFalse($store->has('name'));

        $store->forget('role', 'meta.lang');
        self::assertFalse($store->has('role'));
        self::assertFalse($store->has('meta.lang'));
        self::assertSame([], $store->get('meta'));
    }

    public function testFlashDataLivesForExactlyOneRequest(): void
    {
        $manager = $this->manager();
        $request = Request::create('GET', '/');
        $store = $manager->start($request);

        $store->flash('status', 'Saved.');
        $store->flashInput(['email' => 'a@example.com']);
        $manager->save($store);

        $next = $this->requestWithSession($store->id());
        $carried = $manager->start($next);

        self::assertSame('Saved.', $carried->get('status'));
        self::assertSame('a@example.com', $carried->oldInput()['email'] ?? null);
        self::assertTrue($carried->has('_old_input'));

        $manager->save($carried);

        $third = $manager->start($this->requestWithSession($carried->id()));
        self::assertNull($third->get('status'));
        self::assertSame([], $third->oldInput());
    }

    public function testReflashKeepsFlashDataForAnotherRequest(): void
    {
        $manager = $this->manager();
        $store = $manager->start(Request::create('GET', '/'));
        $store->flash('status', 'Saved.');
        $manager->save($store);

        $second = $manager->start($this->requestWithSession($store->id()));
        $second->reflash();
        $manager->save($second);

        $third = $manager->start($this->requestWithSession($second->id()));
        self::assertSame('Saved.', $third->get('status'));
    }

    public function testRegenerateRotatesTheIdAndDestroysTheOldFile(): void
    {
        $manager = $this->manager();
        $store = $manager->start(Request::create('GET', '/'));
        $store->put('user', 7);
        $manager->save($store);

        $oldId = $store->id();
        $oldFile = $this->path.'/'.$oldId;
        self::assertFileExists($oldFile);

        $store->regenerate();
        $newId = $store->id();

        self::assertNotSame($oldId, $newId);
        self::assertSame(7, $store->get('user'));

        $manager->save($store);

        self::assertFileDoesNotExist($oldFile);
        self::assertSame(7, $manager->start($this->requestWithSession($newId))->get('user'));
    }

    public function testInvalidateClearsDataAndRotatesTheToken(): void
    {
        $store = new Store(Manager::generateId());
        $store->put('user', 7);
        $token = $store->token();

        $store->invalidate();

        self::assertFalse($store->has('user'));
        self::assertArrayHasKey(Store::CSRF_TOKEN, $store->all());
        self::assertNotSame($token, $store->token());
    }

    public function testCsrfTokenIsStableAndLongEnough(): void
    {
        $store = new Store(Manager::generateId());

        $token = $store->token();

        self::assertSame($token, $store->token());
        self::assertSame(64, strlen($token));

        $regenerated = $store->regenerateToken();

        self::assertNotSame($token, $regenerated);
        self::assertSame($regenerated, $store->get(Store::CSRF_TOKEN));
    }

    public function testErrorsAreFlashedAndExposed(): void
    {
        $store = new Store(Manager::generateId());
        $store->flashErrors(['email' => ['Email is required.']]);

        self::assertSame(['email' => ['Email is required.']], $store->errors());
        self::assertSame('Email is required.', $store->firstError('email'));
        self::assertNull($store->firstError('name'));
    }

    public function testManagerPersistsACrossRequestsAndSendsTheCookie(): void
    {
        $manager = $this->manager();
        $store = $manager->start(Request::create('GET', '/'));
        $store->put('cart', ['tape', 'pointer']);
        $manager->save($store);

        $cookie = $manager->cookie($store);

        self::assertSame('brainfuck_session', $cookie->name());
        self::assertSame($store->id(), $cookie->value());
        self::assertGreaterThan(time(), $cookie->expires());

        $restored = $manager->start($this->requestWithSession($store->id(), $cookie->name()));
        self::assertSame(['tape', 'pointer'], $restored->get('cart'));
    }

    public function testInvalidCookieIdsStartAFreshSession(): void
    {
        $manager = $this->manager();
        $store = $manager->start(Request::create('GET', '/', ['Cookie' => 'brainfuck_session=../../etc/passwd']));

        self::assertTrue(Manager::validId($store->id()));
        self::assertFalse($store->has('cart'));
    }

    public function testFileHandlerRejectsPathTraversalIds(): void
    {
        $handler = new FileHandler($this->path);

        $this->expectException(RuntimeException::class);
        $handler->read('../etc/passwd');
    }

    public function testCorruptAndExpiredSessionFilesAreDiscarded(): void
    {
        mkdir($this->path, 0777, true);
        $handler = new FileHandler($this->path, 60);

        $id = Manager::generateId();
        file_put_contents($this->path.'/'.$id, 'not-a-serialized-session');
        self::assertNull($handler->read($id));

        $id = Manager::generateId();
        file_put_contents($this->path.'/'.$id, serialize(['user' => 1]));
        touch($this->path.'/'.$id, time() - 3600);
        self::assertNull($handler->read($id));
        self::assertFileDoesNotExist($this->path.'/'.$id);
    }

    public function testGarbageCollectionRemovesStaleFiles(): void
    {
        mkdir($this->path, 0777, true);
        $handler = new FileHandler($this->path, 60);

        $stale = Manager::generateId();
        $fresh = Manager::generateId();
        file_put_contents($this->path.'/'.$stale, serialize(['a' => 1]));
        file_put_contents($this->path.'/'.$fresh, serialize(['a' => 1]));
        touch($this->path.'/'.$stale, time() - 3600);

        self::assertSame(1, $handler->gc(60));
        self::assertFileDoesNotExist($this->path.'/'.$stale);
        self::assertFileExists($this->path.'/'.$fresh);
    }

    private function manager(): Manager
    {
        return new Manager(new FileHandler($this->path, 7200));
    }

    private function requestWithSession(string $id, string $cookie = 'brainfuck_session'): Request
    {
        return Request::create('GET', '/', ['Cookie' => $cookie.'='.$id]);
    }
}
