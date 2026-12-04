<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Unit;

use DateTimeImmutable;
use Laravel\Brainfuck\Database\Connection;
use Laravel\Brainfuck\Database\DatabaseManager;
use Laravel\Brainfuck\Database\Model;
use Laravel\Brainfuck\Database\Relations\BelongsTo;
use Laravel\Brainfuck\Database\Relations\HasMany;
use Laravel\Brainfuck\Database\Schema\Blueprint;
use Laravel\Brainfuck\Database\Schema\Builder;
use PHPUnit\Framework\TestCase;

final class ModelTest extends TestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        $manager = new DatabaseManager([
            'default' => 'sqlite',
            'connections' => [
                'sqlite' => ['driver' => 'sqlite', 'database' => ':memory:'],
            ],
        ]);

        $this->connection = $manager->connection();

        $schema = new Builder($this->connection);

        $schema->create('posts', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->text('body');
            $table->integer('votes');
            $table->boolean('active');
            $table->text('meta')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        $schema->create('comments', function (Blueprint $table): void {
            $table->id();
            $table->integer('post_id')->nullable();
            $table->string('author');
            $table->text('body');
            $table->timestamps();
        });

        Model::setConnectionResolver($manager);
    }

    protected function tearDown(): void
    {
        Model::setConnectionResolver(null);
    }

    public function testCreateSaveAndFind(): void
    {
        $post = TestPost::create([
            'title' => 'Hello',
            'body' => 'Tape',
            'votes' => 3,
            'active' => true,
            'secret' => 'ignored',
        ]);

        self::assertTrue($post->exists);
        self::assertSame(1, $post->getKey());
        self::assertSame('Hello', $post->title);
        self::assertFalse($post->hasAttribute('secret'));
        self::assertNotNull($post->created_at);
        self::assertNotNull($post->updated_at);

        $found = TestPost::find(1);

        self::assertInstanceOf(TestPost::class, $found);
        self::assertSame('Tape', $found->body);
        self::assertNull(TestPost::find(99));
    }

    public function testCastsAttributes(): void
    {
        $post = TestPost::create([
            'title' => 'Casts',
            'body' => 'Body',
            'votes' => '12',
            'active' => 1,
            'meta' => ['one' => 1],
            'published_at' => new DateTimeImmutable('2026-12-03 10:30:00'),
        ]);

        self::assertSame(12, $post->votes);
        self::assertTrue($post->active);
        self::assertSame(['one' => 1], $post->meta);
        self::assertInstanceOf(DateTimeImmutable::class, $post->published_at);
        self::assertSame('2026-12-03', $post->published_at->format('Y-m-d'));

        $raw = $this->connection->table('posts')->where('id', $post->getKey())->first();
        self::assertIsArray($raw);
        self::assertSame('{"one":1}', $raw['meta']);
        self::assertSame('2026-12-03 10:30:00', $raw['published_at']);
    }

    public function testUpdateOnlyWritesDirtyAttributes(): void
    {
        $post = TestPost::create([
            'title' => 'Before',
            'body' => 'Body',
            'votes' => 1,
            'active' => true,
        ]);

        $post->title = 'After';
        self::assertTrue($post->isDirty());
        self::assertSame(['title' => 'After'], array_diff_assoc($post->getDirty(), ['updated_at' => $post->updated_at]));

        $post->save();

        self::assertFalse($post->isDirty());
        self::assertSame('After', TestPost::find($post->getKey())?->title);

        $post->update(['votes' => 9]);
        self::assertSame(9, TestPost::find($post->getKey())?->votes);
    }

    public function testDelete(): void
    {
        $post = TestPost::create(['title' => 'Gone', 'body' => '', 'votes' => 0, 'active' => false]);

        self::assertTrue($post->delete());
        self::assertFalse($post->exists);
        self::assertNull(TestPost::find($post->getKey()));
        self::assertFalse($post->delete());
    }

    public function testQueryScopesHydrateModels(): void
    {
        TestPost::create(['title' => 'A', 'body' => '', 'votes' => 5, 'active' => true]);
        TestPost::create(['title' => 'B', 'body' => '', 'votes' => 8, 'active' => true]);
        TestPost::create(['title' => 'C', 'body' => '', 'votes' => 2, 'active' => false]);

        $posts = TestPost::query()->where('votes', '>=', 5)->orderBy('votes', 'desc')->get();

        self::assertCount(2, $posts);
        self::assertSame(['B', 'A'], array_map(static fn (TestPost $post): string => $post->title, $posts));
        self::assertSame(3, TestPost::query()->count());
        self::assertTrue(TestPost::query()->where('title', 'A')->exists());
    }

    public function testHasManyAndBelongsTo(): void
    {
        $post = TestPost::create(['title' => 'Rel', 'body' => '', 'votes' => 0, 'active' => true]);

        self::assertInstanceOf(HasMany::class, $post->comments());

        $comment = $post->comments()->create(['author' => 'Ada', 'body' => 'Nice tape.']);

        self::assertSame($post->getKey(), $comment->post_id);
        self::assertCount(1, $post->comments);
        self::assertSame('Ada', $post->comments[0]->author);

        $loaded = TestComment::find($comment->getKey());

        self::assertInstanceOf(TestComment::class, $loaded);
        self::assertInstanceOf(BelongsTo::class, $loaded->post());
        self::assertSame('Rel', $loaded->post?->title);
        self::assertSame(1, $post->comments()->count());
    }

    public function testBelongsToAssociateAndDissociate(): void
    {
        $post = TestPost::create(['title' => 'Owner', 'body' => '', 'votes' => 0, 'active' => true]);
        $comment = TestComment::create(['post_id' => null, 'author' => 'Bob', 'body' => 'Hi']);

        $comment->post()->associate($post);
        $comment->save();

        self::assertSame($post->getKey(), $comment->post_id);
        self::assertSame('Owner', TestComment::find($comment->getKey())?->post?->title);

        $comment->post()->dissociate();
        $comment->save();

        self::assertNull($comment->post_id);
    }

    public function testToArrayHidesAttributes(): void
    {
        $post = TestPost::create([
            'title' => 'Array',
            'body' => 'Body',
            'votes' => 2,
            'active' => true,
            'meta' => ['x' => 'y'],
        ]);

        $array = $post->toArray();

        self::assertSame('Array', $array['title']);
        self::assertSame(['x' => 'y'], $array['meta']);
        self::assertArrayNotHasKey('secret', $array);
    }

    public function testRefreshReloadsAttributes(): void
    {
        $post = TestPost::create(['title' => 'Old', 'body' => '', 'votes' => 0, 'active' => true]);

        $this->connection->table('posts')->where('id', $post->getKey())->update(['title' => 'New']);

        self::assertSame('Old', $post->title);
        $post->refresh();
        self::assertSame('New', $post->title);
    }
}

final class TestPost extends Model
{
    protected string $table = 'posts';

    /** @var list<string> */
    protected array $fillable = ['title', 'body', 'votes', 'active', 'meta', 'published_at'];

    /** @var list<string> */
    protected array $hidden = ['secret'];

    /** @var array<string, string> */
    protected array $casts = [
        'votes' => 'integer',
        'active' => 'boolean',
        'meta' => 'array',
        'published_at' => 'datetime',
    ];

    public function comments(): HasMany
    {
        return $this->hasMany(TestComment::class, 'post_id', 'id');
    }
}

final class TestComment extends Model
{
    protected string $table = 'comments';

    /** @var list<string> */
    protected array $fillable = ['post_id', 'author', 'body'];

    public function post(): BelongsTo
    {
        return $this->belongsTo(TestPost::class, 'post_id', 'id');
    }
}
