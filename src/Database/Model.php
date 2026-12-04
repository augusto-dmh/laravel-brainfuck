<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Database;

use Closure;
use DateTimeImmutable;
use JsonSerializable;
use Laravel\Brainfuck\Database\Relations\BelongsTo;
use Laravel\Brainfuck\Database\Relations\HasMany;
use Laravel\Brainfuck\Database\Relations\Relation;
use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Support\Str;
use ReflectionClass;
use RuntimeException;

/**
 * A small active-record model.
 *
 * Models own attributes, casts, timestamps and relationships. Querying is
 * delegated to {@see ModelQuery}; persistence goes through {@see Connection}.
 */
abstract class Model implements JsonSerializable
{
    /** @var string|null */
    protected $connection = null;

    protected string $table = '';

    protected string $primaryKey = 'id';

    protected bool $incrementing = true;

    protected bool $timestamps = true;

    /** @var list<string> */
    protected array $fillable = [];

    /** @var list<string> */
    protected array $guarded = [];

    /** @var list<string> */
    protected array $hidden = [];

    /** @var array<string, string> */
    protected array $casts = [];

    /** @var array<string, mixed> */
    protected array $attributes = [];

    /** @var array<string, mixed> */
    protected array $original = [];

    /** @var array<string, mixed> */
    protected array $relations = [];

    public bool $exists = false;

    private static ?DatabaseManager $resolver = null;

    /** @param array<string, mixed> $attributes */
    public function __construct(array $attributes = [])
    {
        $this->fill($attributes);
    }

    public static function setConnectionResolver(?DatabaseManager $manager): void
    {
        self::$resolver = $manager;
    }

    public static function resolveConnection(): Connection
    {
        if (self::$resolver !== null) {
            return self::$resolver->connection(static::resolveConnectionName());
        }

        $application = Application::instance();

        if ($application === null) {
            throw new RuntimeException('No application is bootstrapped. Bind a connection resolver first.');
        }

        return $application->db()->connection(static::resolveConnectionName());
    }

    public static function query(): ModelQuery
    {
        return static::newModel()->newQuery();
    }

    /** @param array<string, mixed> $attributes */
    public static function make(array $attributes = []): static
    {
        $model = static::newModel();
        $model->fill($attributes);

        return $model;
    }

    /** @param array<string, mixed> $attributes */
    public static function create(array $attributes = []): static
    {
        $model = static::make($attributes);
        $model->save();

        return $model;
    }

    public static function find(int|string $key): ?static
    {
        /** @var static|null $model */
        $model = static::query()->find($key);

        return $model;
    }

    /** @return list<static> */
    public static function all(): array
    {
        /** @var list<static> $models */
        $models = static::query()->get();

        return $models;
    }

    public function newQuery(): ModelQuery
    {
        return new ModelQuery($this, static::resolveConnection()->table($this->getTable()));
    }

    /** @param array<string, mixed> $attributes */
    public function fill(array $attributes): static
    {
        foreach ($attributes as $key => $value) {
            if ($this->isFillable($key)) {
                $this->setAttribute($key, $value);
            }
        }

        return $this;
    }

    /** @param array<string, mixed> $attributes */
    public function forceFill(array $attributes): static
    {
        foreach ($attributes as $key => $value) {
            $this->setAttribute($key, $value);
        }

        return $this;
    }

    public function save(): bool
    {
        $connection = static::resolveConnection();
        $query = $connection->table($this->getTable());

        if ($this->timestamps) {
            $now = $this->freshTimestamp();

            if (! $this->exists) {
                $this->setAttribute('created_at', $now);
            }

            $this->setAttribute('updated_at', $now);
        }

        if ($this->exists) {
            $dirty = $this->getDirty();

            if ($dirty !== []) {
                $query->where($this->getKeyName(), $this->getKey())->update($dirty);
            }
        } else {
            $attributes = $this->attributes;

            if ($this->incrementing && $this->getKey() === null) {
                unset($attributes[$this->getKeyName()]);
                $id = $query->insertGetId($attributes);
                $this->setAttribute($this->getKeyName(), $id);
            } else {
                $query->insert($attributes);
            }

            $this->exists = true;
        }

        $this->syncOriginal();

        return true;
    }

    /** @param array<string, mixed> $attributes */
    public function update(array $attributes = []): bool
    {
        $this->fill($attributes);

        return $this->save();
    }

    public function delete(): bool
    {
        if (! $this->exists) {
            return false;
        }

        static::resolveConnection()
            ->table($this->getTable())
            ->where($this->getKeyName(), $this->getKey())
            ->delete();

        $this->exists = false;

        return true;
    }

    public function refresh(): static
    {
        $fresh = static::find($this->getKey());

        if ($fresh === null) {
            return $this;
        }

        $this->attributes = $fresh->attributes;
        $this->original = $fresh->original;
        $this->exists = true;

        return $this;
    }

    public function getAttribute(string $key): mixed
    {
        if (array_key_exists($key, $this->attributes)) {
            return $this->castAttribute($key, $this->attributes[$key]);
        }

        if (array_key_exists($key, $this->relations)) {
            return $this->relations[$key];
        }

        if (method_exists($this, $key)) {
            $relation = $this->{$key}();

            if ($relation instanceof Relation) {
                return $this->relations[$key] = $relation->getResults();
            }
        }

        return null;
    }

    public function setAttribute(string $key, mixed $value): void
    {
        $this->attributes[$key] = $this->prepareForStorage($key, $value);
    }

    public function hasAttribute(string $key): bool
    {
        return array_key_exists($key, $this->attributes);
    }

    /** @return array<string, mixed> */
    public function getAttributes(): array
    {
        return $this->attributes;
    }

    /** @param array<string, mixed> $attributes */
    public function setRawAttributes(array $attributes): void
    {
        $this->attributes = $attributes;
    }

    public function getKey(): mixed
    {
        return $this->attributes[$this->primaryKey] ?? null;
    }

    public function getKeyName(): string
    {
        return $this->primaryKey;
    }

    public function getTable(): string
    {
        if ($this->table !== '') {
            return $this->table;
        }

        return Str::plural(Str::snake(Str::classBasename(static::class)));
    }

    public function connectionName(): ?string
    {
        return $this->connection;
    }

    public function usesTimestamps(): bool
    {
        return $this->timestamps;
    }

    /** @return array<string, mixed> */
    public function getDirty(): array
    {
        $dirty = [];

        foreach ($this->attributes as $key => $value) {
            if (! array_key_exists($key, $this->original) || $this->original[$key] !== $value) {
                $dirty[$key] = $value;
            }
        }

        return $dirty;
    }

    public function isDirty(): bool
    {
        return $this->getDirty() !== [];
    }

    public function syncOriginal(): void
    {
        $this->original = $this->attributes;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $result = [];

        foreach ($this->attributes as $key => $value) {
            if (in_array($key, $this->hidden, true)) {
                continue;
            }

            $result[$key] = $this->castAttribute($key, $value);
        }

        return $result;
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    public function __get(string $key): mixed
    {
        return $this->getAttribute($key);
    }

    public function __set(string $key, mixed $value): void
    {
        $this->setAttribute($key, $value);
    }

    public function __isset(string $key): bool
    {
        return isset($this->attributes[$key]) || isset($this->relations[$key]);
    }

    /** @param class-string<Model> $related */
    public function hasMany(string $related, ?string $foreignKey = null, ?string $localKey = null): HasMany
    {
        $foreignKey ??= Str::snake(Str::classBasename(static::class)).'_id';
        $localKey ??= $this->getKeyName();

        return new HasMany($this, $related, $foreignKey, $localKey);
    }

    /** @param class-string<Model> $related */
    public function belongsTo(string $related, ?string $foreignKey = null, ?string $ownerKey = null): BelongsTo
    {
        $relation = $this->guessRelationName();
        $foreignKey ??= Str::snake(
            $relation !== '' ? $relation : Str::classBasename($related),
        ).'_id';

        if ($ownerKey === null) {
            $prototype = static::newInstanceOf($related);
            $ownerKey = $prototype->getKeyName();
        }

        return new BelongsTo($this, $related, $foreignKey, $ownerKey);
    }

    /** @param array<string, mixed> $attributes */
    public static function hydrate(array $attributes): static
    {
        $model = static::newModel();
        $model->attributes = $attributes;
        $model->original = $attributes;
        $model->exists = true;

        return $model;
    }

    protected static function newModel(): static
    {
        $reflection = new ReflectionClass(static::class);
        /** @var static $model */
        $model = $reflection->newInstance();

        return $model;
    }

    /** @param class-string<Model> $class */
    protected static function newInstanceOf(string $class): Model
    {
        $reflection = new ReflectionClass($class);

        return $reflection->newInstance();
    }

    protected static function resolveConnectionName(): ?string
    {
        return static::newModel()->connectionName();
    }

    private function isFillable(string $key): bool
    {
        if (in_array($key, $this->fillable, true)) {
            return true;
        }

        if ($this->fillable !== []) {
            return false;
        }

        return ! in_array($key, $this->guarded, true);
    }

    private function castAttribute(string $key, mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }

        $cast = $this->casts[$key] ?? null;

        return match ($cast) {
            'int', 'integer' => (int) $value,
            'float', 'double', 'real' => (float) $value,
            'bool', 'boolean' => (bool) $value,
            'string' => (string) $value,
            'array', 'json' => is_array($value) ? $value : (array) json_decode((string) $value, true),
            'datetime', 'immutable_datetime' => new DateTimeImmutable((string) $value),
            default => $value,
        };
    }

    private function prepareForStorage(string $key, mixed $value): mixed
    {
        $cast = $this->casts[$key] ?? null;

        return match ($cast) {
            'bool', 'boolean' => $value === null ? null : (int) (bool) $value,
            'array', 'json' => $value === null ? null : json_encode($value, JSON_THROW_ON_ERROR),
            'datetime', 'immutable_datetime' => $value instanceof DateTimeImmutable
                ? $value->format('Y-m-d H:i:s')
                : $value,
            default => $value,
        };
    }

    private function freshTimestamp(): string
    {
        return date('Y-m-d H:i:s');
    }

    private function guessRelationName(): string
    {
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 3);
        $name = $trace[1]['function'] ?? '';

        return $name === 'belongsTo' ? '' : $name;
    }
}
