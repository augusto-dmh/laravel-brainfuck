# Database

The host owns the database. PDO speaks SQLite, MySQL and PostgreSQL; the
application reads rows and renders them through Brainfuck.

```php
use App\Models\Post;

$post = Post::create([
    'title' => 'The tape remembers',
    'body' => 'SQLite does too.',
    'published_at' => date('Y-m-d H:i:s'),
]);

$recent = Post::query()
    ->where('published_at', '<=', date('Y-m-d H:i:s'))
    ->orderBy('id', 'desc')
    ->limit(10)
    ->get();
```

## Configuration

`config/database.php` names a default connection and describes each one:

```php
return [
    'default' => Env::get('DB_CONNECTION', 'sqlite'),
    'connections' => [
        'sqlite' => ['driver' => 'sqlite', 'database' => database_path('database.sqlite')],
        'mysql' => [
            'driver' => 'mysql',
            'host' => Env::get('DB_HOST', '127.0.0.1'),
            'port' => (int) Env::get('DB_PORT', '3306'),
            'database' => Env::get('DB_DATABASE', 'brainfuck'),
            'username' => Env::get('DB_USERNAME', 'root'),
            'password' => Env::get('DB_PASSWORD', ''),
        ],
    ],
];
```

`DatabaseManager` resolves connections by name and exposes the schema builder.
`Connection` wraps PDO with bound values, driver-aware identifier quoting,
`select`, `statement`, `table()` and `transaction()`.

```php
$connection = app()->db()->connection();

$connection->transaction(function () use ($connection): void {
    $connection->table('posts')->insert(['title' => 'Atomic', 'body' => 'All or nothing.']);
});
```

## Query builder

| Method | Purpose |
|---|---|
| `select`, `where`, `orWhere`, `whereIn` | Choose rows and columns |
| `whereNull`, `whereNotNull` | Null checks |
| `orderBy`, `limit`, `offset` | Ordering and paging |
| `get`, `first`, `value`, `count`, `exists` | Read |
| `insert`, `insertGetId`, `update`, `delete` | Write |
| `paginate`, `toSql` | Pages and debugging |

Values are always bound. A column or table name is quoted by the connection, so
reserved words work and a value can never become SQL.

## Models

A model maps a table, a fillable list, optional casts, timestamps and
relations. The demo's `Post` is small on purpose:

```php
final class Post extends Model
{
    protected string $table = 'posts';

    /** @var list<string> */
    protected array $fillable = ['user_id', 'title', 'body', 'image_path', 'published_at'];

    /** @var array<string, string> */
    protected array $casts = ['published_at' => 'datetime'];

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class, 'post_id', 'id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }
}
```

- `create()` fills and saves; `make()` fills without saving.
- `save()` inserts or updates from the dirty attributes and maintains
  `created_at` / `updated_at`.
- `find()`, `query()`, `all()`, `update()`, `delete()` and `refresh()` cover the
  rest of the active-record surface.
- Casts include `int`, `float`, `bool`, `string`, `array`/`json` and
  `datetime`/`immutable_datetime`.
- `toArray()` and `jsonSerialize()` hide the `hidden` attributes.
- `hasMany` and `belongsTo` hydrate related models on first access.

## Schema and migrations

Migrations are anonymous classes that receive the schema builder:

```php
return new class {
    public function up(Builder $schema): void
    {
        $schema->create('posts', function (Blueprint $table): void {
            $table->id();
            $table->integer('user_id')->nullable();
            $table->string('title');
            $table->text('body');
            $table->timestamps();
            $table->index('user_id');
        });
    }

    public function down(Builder $schema): void
    {
        $schema->dropIfExists('posts');
    }
};
```

`Blueprint` has `id`, `increments`, `bigIncrements`, `string`, `text`,
`integer`, `bigInteger`, `boolean`, `timestamp`, `datetime`, `timestamps`,
`index`, `unique` and `primary`. `Builder::table()` alters an existing table;
on SQLite a new column must be nullable or carry a default.

```bash
php artisan migrate
php artisan migrate:rollback --step=1
php artisan migrate:status
php artisan migrate:fresh --seed
```

## Seeders and factories

Seeders extend `Database\Seeder`; `call()` runs another seeder in order. The
demo seeds the user first, then the posts, so posts can carry an author.

```php
final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(UserSeeder::class);
        $this->call(PostSeeder::class);
    }
}
```

Factories build models for tests and seeding:

```php
$post = PostFactory::new()->state(['title' => 'Pinned'])->create();
$many = CommentFactory::new()->count(3)->createMany(['post_id' => $post->getKey()]);
```

## Inspecting the database

```bash
php artisan db:show     # connection, tables and row counts
php artisan about       # driver, database path, table count
```

Next: [authentication](auth.md).
