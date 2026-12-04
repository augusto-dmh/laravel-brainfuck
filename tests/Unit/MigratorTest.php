<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Unit;

use Laravel\Brainfuck\Database\Connection;
use Laravel\Brainfuck\Database\Migrations\Migrator;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MigratorTest extends TestCase
{
    private string $path = '';

    private Connection $connection;

    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir().'/bf-migrations-'.bin2hex(random_bytes(4));
        mkdir($this->path, 0777, true);
        $this->connection = new Connection(['driver' => 'sqlite', 'database' => ':memory:']);
    }

    protected function tearDown(): void
    {
        if ($this->path !== '') {
            foreach (glob($this->path.'/*.php') ?: [] as $file) {
                @unlink($file);
            }

            @rmdir($this->path);
        }
    }

    public function testMigrateStatusAndSecondRun(): void
    {
        $this->writeMigration('2026_01_01_000001_create_posts_table', 'posts');
        $this->writeMigration('2026_01_01_000002_create_comments_table', 'comments');

        $migrator = new Migrator($this->connection, $this->path);

        self::assertFalse($migrator->repositoryExists());

        $ran = $migrator->migrate();

        self::assertSame([
            '2026_01_01_000001_create_posts_table',
            '2026_01_01_000002_create_comments_table',
        ], $ran);

        self::assertTrue($migrator->repositoryExists());
        self::assertTrue($this->connection->table('posts')->count() === 0);
        self::assertContains('posts', $this->connection->tables());
        self::assertContains('comments', $this->connection->tables());
        self::assertContains('migrations', $this->connection->tables());

        $status = $migrator->status();

        self::assertCount(2, $status);
        self::assertTrue($status[0]['ran']);
        self::assertSame(1, $status[0]['batch']);
        self::assertTrue($status[1]['ran']);

        self::assertSame([], $migrator->migrate());
    }

    public function testBatchesAndRollback(): void
    {
        $this->writeMigration('2026_01_01_000001_create_posts_table', 'posts');
        $migrator = new Migrator($this->connection, $this->path);
        $migrator->migrate();

        $this->writeMigration('2026_01_01_000002_create_comments_table', 'comments');
        self::assertSame(['2026_01_01_000002_create_comments_table'], $migrator->migrate());

        $rolledBack = $migrator->rollback(1);

        self::assertSame(['2026_01_01_000002_create_comments_table'], $rolledBack);
        self::assertNotContains('comments', $this->connection->tables());
        self::assertContains('posts', $this->connection->tables());

        $status = $migrator->status();
        self::assertFalse($status[1]['ran']);

        $rolledBack = $migrator->rollback(1);

        self::assertSame(['2026_01_01_000001_create_posts_table'], $rolledBack);
        self::assertNotContains('posts', $this->connection->tables());
    }

    public function testRollbackRejectsInvalidSteps(): void
    {
        $migrator = new Migrator($this->connection, $this->path);

        $this->expectException(\InvalidArgumentException::class);
        $migrator->rollback(0);
    }

    public function testFreshDropsEverythingAndMigratesAgain(): void
    {
        $this->writeMigration('2026_01_01_000001_create_posts_table', 'posts');
        $migrator = new Migrator($this->connection, $this->path);
        $migrator->migrate();

        $this->connection->table('posts')->insert(['title' => 'one', 'body' => 'two']);

        $migrator->fresh();

        self::assertContains('posts', $this->connection->tables());
        self::assertSame(0, $this->connection->table('posts')->count());
        self::assertTrue($migrator->status()[0]['ran']);
    }

    public function testInvalidMigrationFilesAreReported(): void
    {
        file_put_contents($this->path.'/2026_01_01_000001_broken.php', "<?php\n\nreturn 'not an object';\n");

        $migrator = new Migrator($this->connection, $this->path);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('broken');
        $migrator->migrate();
    }

    public function testMissingMethodIsReported(): void
    {
        file_put_contents($this->path.'/2026_01_01_000001_incomplete.php', <<<'PHP'
<?php

return new class {
    public function up(\Laravel\Brainfuck\Database\Schema\Builder $schema): void
    {
    }
};
PHP);

        $migrator = new Migrator($this->connection, $this->path);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('down');
        $migrator->migrate();
    }

    private function writeMigration(string $name, string $table): void
    {
        $contents = <<<PHP
<?php

use Laravel\\Brainfuck\\Database\\Schema\\Blueprint;
use Laravel\\Brainfuck\\Database\\Schema\\Builder;

return new class {
    public function up(Builder \$schema): void
    {
        \$schema->create('{$table}', function (Blueprint \$table): void {
            \$table->id();
            \$table->string('title');
            \$table->text('body');
        });
    }

    public function down(Builder \$schema): void
    {
        \$schema->dropIfExists('{$table}');
    }
};
PHP;

        file_put_contents($this->path.'/'.$name.'.php', $contents);
    }
}
