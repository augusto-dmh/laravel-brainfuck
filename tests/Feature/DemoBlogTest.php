<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Feature;

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Laravel\Brainfuck\Hashing\Hasher;
use Laravel\Brainfuck\Http\Router;
use Laravel\Brainfuck\Http\UploadedFile;
use Laravel\Brainfuck\Mail\MailManager;
use Laravel\Brainfuck\Mail\Transports\ArrayTransport;
use Laravel\Brainfuck\Queue\FailedJobRepository;
use Laravel\Brainfuck\Queue\QueueManager;
use Laravel\Brainfuck\Queue\Worker;
use Laravel\Brainfuck\Testing\TestCase;

final class DemoBlogTest extends TestCase
{
    private User $author;

    private User $reader;

    private Post $post;

    private Comment $readerComment;

    /**
     * @return array<string, array<string, mixed>>
     */
    protected function defineConfig(): array
    {
        return [
            'auth' => [
                'defaults' => ['guard' => 'web', 'provider' => 'users', 'passwords' => 'users'],
                'guards' => [
                    'web' => ['driver' => 'session', 'provider' => 'users'],
                ],
                'providers' => [
                    'users' => ['driver' => 'eloquent', 'model' => User::class],
                ],
                'remember' => 576000,
            ],
            'hashing' => [
                'driver' => 'bcrypt',
                'bcrypt' => ['rounds' => 4],
            ],
            'mail' => [
                'default' => 'array',
                'from' => ['address' => 'blog@example.test', 'name' => 'Laravel Brainfuck'],
                'mailers' => ['array' => ['transport' => 'array']],
            ],
            'filesystems' => [
                'default' => 'public',
                'disks' => [
                    'public' => [
                        'driver' => 'local',
                        'root' => $this->basePath('public'),
                        'url' => 'http://localhost/storage',
                    ],
                ],
            ],
        ];
    }

    protected function routes(Router $router): void
    {
        $demo = require dirname(__DIR__, 2).'/app/routes.php';
        self::assertInstanceOf(Router::class, $demo);

        $this->router = $demo;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrate();

        $hasher = $this->app->make(Hasher::class);
        self::assertInstanceOf(Hasher::class, $hasher);
        $password = $hasher->make('password');

        $this->author = User::create([
            'name' => 'Post Author',
            'email' => 'author@example.test',
            'password' => $password,
        ]);

        $this->reader = User::create([
            'name' => 'Curious Reader',
            'email' => 'reader@example.test',
            'password' => $password,
        ]);

        $this->post = Post::create([
            'user_id' => $this->author->getKey(),
            'title' => 'Comments are just bytes with opinions',
            'body' => 'A post that will collect comments.',
            'published_at' => date('Y-m-d H:i:s'),
        ]);

        $this->readerComment = Comment::create([
            'post_id' => $this->post->getKey(),
            'user_id' => $this->reader->getKey(),
            'author' => 'Curious Reader',
            'body' => 'First! The tape approves.',
        ]);
    }

    public function testGuestsCannotPostAComment(): void
    {
        $this->get('/login')->assertOk();
        $token = $this->csrfTokenFrom($this->get('/login')->body());

        $this->post('/blog/'.$this->post->getKey().'/comments', [
            '_token' => $token,
            'body' => 'A guest tries to speak.',
        ])->assertRedirect('/login');

        $this->assertDatabaseMissing('comments', ['body' => 'A guest tries to speak.']);
    }

    public function testACommentRequiresACsrfToken(): void
    {
        $this->actingAs($this->reader);

        $this->post('/blog/'.$this->post->getKey().'/comments', [
            'body' => 'No token, no comment.',
        ])->assertStatus(419);
    }

    public function testACommentIsStoredAndTheAuthorIsNotified(): void
    {
        $this->actingAs($this->reader);

        $this->post('/blog/'.$this->post->getKey().'/comments', [
            '_token' => $this->csrfToken(),
            'body' => 'This frame is load-bearing.',
        ])->assertRedirect('/blog/'.$this->post->getKey());

        $this->assertDatabaseHas('comments', [
            'post_id' => $this->post->getKey(),
            'user_id' => $this->reader->getKey(),
            'body' => 'This frame is load-bearing.',
        ]);
        $this->assertDatabaseHas('notifications', ['notifiable_type' => User::class]);
        $this->assertDatabaseCount('notifications', 1);

        $messages = $this->transport()->messages();
        self::assertCount(1, $messages);
        self::assertSame(['author@example.test'], $messages[0]->recipients());
        self::assertStringContainsString('New comment on', $messages[0]->subjectLine());
        self::assertStringContainsString('This frame is load-bearing.', $messages[0]->textBody());
    }

    public function testAnEmptyCommentIsRejectedWithValidation(): void
    {
        $this->actingAs($this->reader);

        $this->post('/blog/'.$this->post->getKey().'/comments', [
            '_token' => $this->csrfToken(),
            'body' => '',
        ], ['Referer' => '/blog/'.$this->post->getKey()])
            ->assertRedirect('/blog/'.$this->post->getKey());

        $this->assertDatabaseCount('comments', 1);

        $this->get('/blog/'.$this->post->getKey())
            ->assertOk()
            ->assertSee('The body field is required.');
    }

    public function testAnAuthorDeletesTheirOwnComment(): void
    {
        $this->actingAs($this->reader);

        $this->delete('/comments/'.$this->readerComment->getKey(), [
            'X-CSRF-TOKEN' => $this->csrfToken(),
        ])->assertRedirect('/blog/'.$this->post->getKey());

        $this->assertDatabaseMissing('comments', ['id' => $this->readerComment->getKey()]);
    }

    public function testAnAuthorCannotDeleteSomeoneElsesComment(): void
    {
        $this->actingAs($this->author);

        $this->delete('/comments/'.$this->readerComment->getKey(), [
            'X-CSRF-TOKEN' => $this->csrfToken(),
        ])->assertStatus(403);

        $this->assertDatabaseHas('comments', ['id' => $this->readerComment->getKey()]);
    }

    public function testTheAuthorUploadsACoverImage(): void
    {
        $this->actingAs($this->author);

        $this->postFiles('/blog/'.$this->post->getKey().'/image', [
            'image' => UploadedFile::fake('cover.png', $this->pngBytes()),
        ], ['_token' => $this->csrfToken()])
            ->assertRedirect('/blog/'.$this->post->getKey());

        $post = Post::find($this->post->getKey());
        self::assertNotNull($post);

        $path = $post->getAttribute('image_path');
        self::assertIsString($path);
        self::assertStringStartsWith('posts/'.$this->post->getKey().'/', $path);
        self::assertStringEndsWith('.png', $path);
        self::assertFileExists($this->basePath('public/'.$path));

        $this->get('/blog/'.$this->post->getKey())
            ->assertOk()
            ->assertSee('/storage/'.$path);
    }

    public function testOnlyTheAuthorUploadsACoverImage(): void
    {
        $this->actingAs($this->reader);

        $this->postFiles('/blog/'.$this->post->getKey().'/image', [
            'image' => UploadedFile::fake('cover.png', $this->pngBytes()),
        ], ['_token' => $this->csrfToken()])
            ->assertStatus(403);

        $post = Post::find($this->post->getKey());
        self::assertNotNull($post);
        self::assertNull($post->getAttribute('image_path'));
    }

    public function testANonImageUploadIsRejected(): void
    {
        $this->actingAs($this->author);

        $this->postFiles('/blog/'.$this->post->getKey().'/image', [
            'image' => UploadedFile::fake('notes.txt', 'plain text pretending to be art'),
        ], ['_token' => $this->csrfToken()])
            ->assertStatus(302);

        $post = Post::find($this->post->getKey());
        self::assertNotNull($post);
        self::assertNull($post->getAttribute('image_path'));
    }

    public function testTheCommentNotificationWaitsForTheQueue(): void
    {
        $this->app->config()->set('queue.default', 'database');
        $this->actingAs($this->reader);

        $this->post('/blog/'.$this->post->getKey().'/comments', [
            '_token' => $this->csrfToken(),
            'body' => 'Queued with care.',
        ])->assertRedirect('/blog/'.$this->post->getKey());

        self::assertCount(0, $this->transport()->messages());
        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount('jobs', 1);

        $manager = $this->app->make(QueueManager::class);
        self::assertInstanceOf(QueueManager::class, $manager);

        $worker = new Worker($manager, new FailedJobRepository());
        self::assertSame(1, $worker->work(maxJobs: 1, stopWhenEmpty: true, memory: 0));

        self::assertCount(1, $this->transport()->messages());
        $this->assertDatabaseCount('notifications', 1);
    }

    public function testThePostShowsTheCommentFormToSignedInUsers(): void
    {
        $this->get('/blog/'.$this->post->getKey())
            ->assertOk()
            ->assertSee('Sign in')
            ->assertSee('Curious Reader');

        $this->actingAs($this->reader);
        $body = $this->get('/blog/'.$this->post->getKey())->assertOk()->body();
        self::assertStringContainsString('Post comment', $body);
        self::assertStringContainsString('action="/comments/'.$this->readerComment->getKey().'"', $body);
    }

    private function transport(): ArrayTransport
    {
        $mail = $this->app->make(MailManager::class);
        self::assertInstanceOf(MailManager::class, $mail);

        $transport = $mail->mailer()->transport();
        self::assertInstanceOf(ArrayTransport::class, $transport);

        return $transport;
    }

    private function csrfTokenFrom(string $body): string
    {
        self::assertSame(1, preg_match('/name="_token" value="([a-f0-9]+)"/', $body, $matches));

        return $matches[1];
    }

    private function pngBytes(): string
    {
        $bytes = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAFgwJ/lK3oAAAAAElFTkSuQmCC',
            true,
        );
        self::assertIsString($bytes);

        return $bytes;
    }
}
