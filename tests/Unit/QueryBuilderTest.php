<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Unit;

use Laravel\Brainfuck\Database\Connection;
use Laravel\Brainfuck\Database\DatabaseManager;
use PHPUnit\Framework\TestCase;

final class QueryBuilderTest extends TestCase
{
    private function connection(): Connection
    {
        $connection = new Connection(['driver' => 'sqlite', 'database' => ':memory:']);
        $connection->statement(
            'create table users (
                id integer primary key autoincrement,
                name text not null,
                votes integer not null default 0,
                city text
            )',
        );

        return $connection;
    }

    public function testInsertInsertGetIdAndGet(): void
    {
        $connection = $this->connection();

        self::assertTrue($connection->table('users')->insert(['name' => 'Ada', 'votes' => 3, 'city' => 'London']));
        self::assertSame(2, $connection->table('users')->insertGetId(['name' => 'Grace', 'votes' => 5]));

        $rows = $connection->table('users')->orderBy('id')->get();
        self::assertCount(2, $rows);
        self::assertSame('Ada', $rows[0]['name']);
        self::assertSame('London', $rows[0]['city']);
        self::assertSame('Grace', $rows[1]['name']);
    }

    public function testFirstValueCountAndExists(): void
    {
        $connection = $this->connection();
        $connection->table('users')->insert(['name' => 'Ada', 'votes' => 3]);
        $connection->table('users')->insert(['name' => 'Grace', 'votes' => 5]);

        $first = $connection->table('users')->where('id', 1)->first();
        self::assertIsArray($first);
        self::assertSame('Ada', $first['name']);

        self::assertNull($connection->table('users')->where('id', 99)->first());
        self::assertSame('Grace', $connection->table('users')->where('id', 2)->value('name'));
        self::assertNull($connection->table('users')->where('id', 99)->value('name'));

        self::assertSame(2, $connection->table('users')->count());
        self::assertSame(1, $connection->table('users')->where('votes', '>', 4)->count());
        self::assertSame(
            2,
            $connection->table('users')->select(['name'])->orderBy('name')->count(),
        );

        self::assertTrue($connection->table('users')->select(['name'])->exists());
        self::assertFalse($connection->table('users')->where('id', 99)->exists());
    }

    public function testWhereOrWhereWhereInAndNullChecks(): void
    {
        $connection = $this->connection();
        $connection->table('users')->insert(['name' => 'Ada', 'votes' => 3, 'city' => 'London']);
        $connection->table('users')->insert(['name' => 'Grace', 'votes' => 5, 'city' => 'New York']);
        $connection->table('users')->insert(['name' => 'Linus', 'votes' => 1, 'city' => null]);

        $rows = $connection->table('users')->where('votes', '>', 4)->orWhere('name', 'Linus')->orderBy('id')->get();
        self::assertCount(2, $rows);
        self::assertSame('Grace', $rows[0]['name']);
        self::assertSame('Linus', $rows[1]['name']);

        $rows = $connection->table('users')->where('votes', 3)->get();
        self::assertCount(1, $rows);
        self::assertSame('Ada', $rows[0]['name']);

        $rows = $connection->table('users')->whereIn('name', ['Ada', 'Linus'])->orderBy('id')->get();
        self::assertCount(2, $rows);
        self::assertSame('Ada', $rows[0]['name']);
        self::assertSame('Linus', $rows[1]['name']);

        $rows = $connection->table('users')->whereNull('city')->get();
        self::assertCount(1, $rows);
        self::assertSame('Linus', $rows[0]['name']);

        $rows = $connection->table('users')->whereNotNull('city')->orderBy('id')->get();
        self::assertCount(2, $rows);

        $rows = $connection->table('users')->where('city', null)->get();
        self::assertCount(1, $rows);
        self::assertSame('Linus', $rows[0]['name']);
    }

    public function testOrderByLimitAndOffset(): void
    {
        $connection = $this->connection();
        foreach ([['A', 1], ['B', 2], ['C', 3], ['D', 4], ['E', 5]] as [$name, $votes]) {
            $connection->table('users')->insert(['name' => $name, 'votes' => $votes]);
        }

        $rows = $connection->table('users')->orderBy('votes', 'desc')->limit(2)->offset(1)->get();
        self::assertCount(2, $rows);
        self::assertSame('D', $rows[0]['name']);
        self::assertSame('C', $rows[1]['name']);

        $rows = $connection->table('users')->orderBy('id')->offset(4)->get();
        self::assertCount(1, $rows);
        self::assertSame('E', $rows[0]['name']);

        $first = $connection->table('users')->orderBy('id')->first();
        self::assertIsArray($first);
        self::assertSame('A', $first['name']);
    }

    public function testUpdateAndDelete(): void
    {
        $connection = $this->connection();
        $connection->table('users')->insert(['name' => 'Ada', 'votes' => 3]);
        $connection->table('users')->insert(['name' => 'Grace', 'votes' => 5]);

        self::assertSame(1, $connection->table('users')->where('name', 'Ada')->update(['votes' => 10]));
        self::assertSame(10, $connection->table('users')->where('name', 'Ada')->value('votes'));

        self::assertSame(1, $connection->table('users')->where('votes', '<', 6)->delete());
        self::assertSame(1, $connection->table('users')->count());

        self::assertSame(1, $connection->table('users')->delete());
        self::assertSame(0, $connection->table('users')->count());
    }

    public function testEmptyWhereInCompilesToFalse(): void
    {
        $connection = $this->connection();
        $connection->table('users')->insert(['name' => 'Ada']);

        $builder = $connection->table('users')->whereIn('id', []);
        self::assertStringContainsString('1 = 0', $builder->toSql());
        self::assertSame([], $builder->get());
        self::assertSame(0, $builder->count());
        self::assertFalse($builder->exists());
    }

    public function testUnknownWhereOperatorThrows(): void
    {
        $connection = $this->connection();

        $this->expectException(\InvalidArgumentException::class);
        $connection->table('users')->where('votes', 'between', 1);
    }

    public function testInvalidOrderDirectionThrows(): void
    {
        $connection = $this->connection();

        $this->expectException(\InvalidArgumentException::class);
        $connection->table('users')->orderBy('name', 'sideways');
    }

    public function testNegativeLimitAndOffsetThrow(): void
    {
        $connection = $this->connection();

        try {
            $connection->table('users')->limit(-1);
            self::fail('Negative limit should throw.');
        } catch (\InvalidArgumentException) {
            self::assertTrue(true);
        }

        $this->expectException(\InvalidArgumentException::class);
        $connection->table('users')->offset(-1);
    }

    public function testEmptyInsertAndUpdateValuesThrow(): void
    {
        $connection = $this->connection();

        try {
            $connection->table('users')->insert([]);
            self::fail('Empty insert should throw.');
        } catch (\InvalidArgumentException) {
            self::assertTrue(true);
        }

        $this->expectException(\InvalidArgumentException::class);
        $connection->table('users')->update([]);
    }

    public function testTransactionCommitsOnSuccess(): void
    {
        $connection = $this->connection();

        $result = $connection->transaction(function (Connection $connection): string {
            $connection->table('users')->insert(['name' => 'Ada']);

            return 'committed';
        });

        self::assertSame('committed', $result);
        self::assertSame(1, $connection->table('users')->count());
    }

    public function testTransactionRollsBackOnThrowableAndRethrows(): void
    {
        $connection = $this->connection();

        try {
            $connection->transaction(function (Connection $connection): void {
                $connection->table('users')->insert(['name' => 'Ada']);
                throw new \RuntimeException('rollback please');
            });
            self::fail('Transaction should have rethrown.');
        } catch (\RuntimeException $exception) {
            self::assertSame('rollback please', $exception->getMessage());
        }

        self::assertSame(0, $connection->table('users')->count());
    }

    public function testQualifiedColumnIdentifiersAreQuotedPerPart(): void
    {
        $connection = $this->connection();

        self::assertSame(
            'select * from "users" where "users"."name" = ?',
            $connection->table('users')->where('users.name', 'Ada')->toSql(),
        );
        self::assertSame('"users"."name"', $connection->quote('users.name'));
        self::assertSame('*', $connection->quote('*'));
        self::assertSame('"users".*', $connection->quote('users.*'));
    }

    public function testToSqlShape(): void
    {
        $connection = $this->connection();

        $sql = $connection->table('users')
            ->select(['id', 'users.name'])
            ->where('votes', '>', 10)
            ->where('city', 'London')
            ->orWhere('name', 'Linus')
            ->orderBy('votes', 'desc')
            ->limit(5)
            ->offset(10)
            ->toSql();

        self::assertSame(
            'select "id", "users"."name" from "users"'
            .' where "votes" > ? and "city" = ? or "name" = ?'
            .' order by "votes" desc limit 5 offset 10',
            $sql,
        );
    }

    public function testDriverSpecificIdentifierQuoting(): void
    {
        $mysql = new Connection(['driver' => 'mysql', 'database' => 'app']);

        self::assertSame('mysql', $mysql->driver());
        self::assertSame('`users`.`name`', $mysql->quote('users.name'));

        $connection = $this->connection();
        self::assertSame('sqlite', $connection->driver());
        self::assertSame('"users"."name"', $connection->quote('users.name'));
    }

    public function testTablesListsUserTables(): void
    {
        $connection = $this->connection();

        self::assertSame(['users'], $connection->tables());
    }

    public function testDatabaseManagerResolvesConnectionsAndBuilders(): void
    {
        $manager = new DatabaseManager([
            'default' => 'sqlite',
            'connections' => [
                'sqlite' => ['driver' => 'sqlite', 'database' => ':memory:'],
            ],
        ]);

        self::assertSame('sqlite', $manager->getDefaultConnection());
        self::assertSame($manager->connection(), $manager->connection('sqlite'));

        $manager->connection()->statement(
            'create table users (id integer primary key autoincrement, name text not null)',
        );
        $manager->table('users')->insert(['name' => 'Ada']);

        self::assertSame(1, $manager->table('users')->count());
        self::assertSame(['users'], $manager->connection()->tables());

        $manager->setDefaultConnection('other');
        self::assertSame('other', $manager->getDefaultConnection());
    }

    public function testUnknownDatabaseConnectionThrows(): void
    {
        $manager = new DatabaseManager([
            'default' => 'sqlite',
            'connections' => [],
        ]);

        $this->expectException(\InvalidArgumentException::class);
        $manager->connection();
    }
}
