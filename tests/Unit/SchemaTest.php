<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Unit;

use Laravel\Brainfuck\Database\Connection;
use Laravel\Brainfuck\Database\Schema\Blueprint;
use Laravel\Brainfuck\Database\Schema\Builder;
use PDOException;
use PHPUnit\Framework\TestCase;

final class SchemaTest extends TestCase
{
    private Connection $connection;

    private Builder $schema;

    protected function setUp(): void
    {
        $this->connection = new Connection(['driver' => 'sqlite', 'database' => ':memory:']);
        $this->schema = new Builder($this->connection);
    }

    public function testCreateTableWithColumnsIndexesAndTimestamps(): void
    {
        $this->schema->create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->text('bio')->nullable();
            $table->integer('age')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->index(['name', 'active']);
        });

        self::assertTrue($this->schema->hasTable('users'));
        self::assertSame(['users'], $this->schema->tables());

        $columns = $this->connection->select('PRAGMA table_info("users")');
        $byName = [];

        foreach ($columns as $column) {
            self::assertIsString($column['name']);
            $byName[$column['name']] = $column;
        }

        self::assertArrayHasKey('id', $byName);
        self::assertSame(1, (int) $byName['id']['pk']);
        self::assertSame('varchar(255)', $byName['name']['type']);
        self::assertSame(1, (int) $byName['name']['notnull']);
        self::assertSame(0, (int) $byName['bio']['notnull']);
        self::assertSame('0', $byName['age']['dflt_value']);
        self::assertSame('1', $byName['active']['dflt_value']);
        self::assertArrayHasKey('created_at', $byName);
        self::assertArrayHasKey('updated_at', $byName);

        $indexes = $this->connection->select('PRAGMA index_list("users")');
        $names = array_column($indexes, 'name');

        self::assertContains('users_email_unique', $names);
        self::assertContains('users_name_active_index', $names);
    }

    public function testInsertHonoursDefaultsAndConstraints(): void
    {
        $this->schema->create('things', function (Blueprint $table): void {
            $table->id();
            $table->string('label');
            $table->integer('count')->default(2);
            $table->boolean('enabled')->default(true);
        });

        $this->connection->statement('insert into "things" ("label") values (?)', ['first']);

        $row = $this->connection->table('things')->first();

        self::assertIsArray($row);
        self::assertSame('first', $row['label']);
        self::assertSame(2, $row['count']);
        self::assertSame(1, $row['enabled']);

        $this->expectException(PDOException::class);
        $this->connection->statement('insert into "things" ("id") values (1)');
    }

    public function testAlterTableAddsColumnsAndIndexes(): void
    {
        $this->schema->create('posts', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
        });

        $this->schema->table('posts', function (Blueprint $table): void {
            $table->string('slug')->nullable();
            $table->integer('views')->default(0);
            $table->index('slug');
        });

        $columns = array_column($this->connection->select('PRAGMA table_info("posts")'), 'name');

        self::assertContains('slug', $columns);
        self::assertContains('views', $columns);
        self::assertContains('posts_slug_index', array_column($this->connection->select('PRAGMA index_list("posts")'), 'name'));
    }

    public function testAlterRejectsUnsupportedNoDefaultColumnOnSqlite(): void
    {
        $this->schema->create('notes', function (Blueprint $table): void {
            $table->id();
        });

        $this->expectException(\InvalidArgumentException::class);
        $this->schema->table('notes', function (Blueprint $table): void {
            $table->string('body');
        });
    }

    public function testDropAndDropIfExists(): void
    {
        $this->schema->create('temporary', function (Blueprint $table): void {
            $table->id();
        });

        $this->schema->drop('temporary');
        self::assertFalse($this->schema->hasTable('temporary'));

        $this->schema->dropIfExists('temporary');
        self::assertFalse($this->schema->hasTable('temporary'));
    }

    public function testDuplicateCreateFails(): void
    {
        $this->schema->create('dupes', function (Blueprint $table): void {
            $table->id();
        });

        $this->expectException(PDOException::class);
        $this->schema->create('dupes', function (Blueprint $table): void {
            $table->id();
        });
    }

    public function testDropAllTables(): void
    {
        $this->schema->create('one', function (Blueprint $table): void {
            $table->id();
        });
        $this->schema->create('two', function (Blueprint $table): void {
            $table->id();
        });

        $this->schema->dropAllTables();

        self::assertSame([], $this->schema->tables());
    }

    public function testGetConnection(): void
    {
        self::assertSame($this->connection, $this->schema->getConnection());
    }
}
