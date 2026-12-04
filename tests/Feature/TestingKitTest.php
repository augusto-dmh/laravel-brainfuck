<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Feature;

use Laravel\Brainfuck\Database\Factory;
use Laravel\Brainfuck\Database\Model;
use Laravel\Brainfuck\Database\Schema\Blueprint;
use Laravel\Brainfuck\Http\Request;
use Laravel\Brainfuck\Http\Response;
use Laravel\Brainfuck\Http\Router;
use Laravel\Brainfuck\Testing\TestCase;

final class TestingKitTest extends TestCase
{
    protected function routes(Router $router): void
    {
        $router->get('/hello/{name}', static fn (string $name): Response => Response::text('Hello '.$name));
        $router->post('/echo', static fn (Request $request): Response => Response::json($request->all()));
        $router->get('/redirect', static fn (): Response => Response::redirect('/hello/there'));
        $router->get('/json', static fn (): Response => Response::json(['user' => ['name' => 'Tape']], 201));
    }

    public function testRequestsAreDispatchedThroughTheKernel(): void
    {
        $this->get('/hello/tape')
            ->assertOk()
            ->assertSee('Hello tape')
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
    }

    public function testFormAndJsonPostsAreParsed(): void
    {
        $this->post('/echo', ['name' => 'form'])
            ->assertOk()
            ->assertJsonPath('name', 'form');

        $this->postJson('/echo', ['name' => 'json'])
            ->assertOk()
            ->assertJsonPath('name', 'json');
    }

    public function testStatusHeadersAndRedirects(): void
    {
        $this->get('/json')->assertStatus(201)->assertJsonPath('user.name', 'Tape');
        $this->get('/redirect')->assertRedirect('/hello/there');
        $this->get('/missing')->assertStatus(404)->assertDontSee('Hello');
    }

    public function testMigrationsRunAgainstTheTestDatabase(): void
    {
        $this->migrate();

        $tables = $this->app->db()->connection()->tables();
        self::assertContains('posts', $tables);
        self::assertContains('jobs', $tables);
        self::assertContains('workflow_executions', $tables);
        $this->assertDatabaseCount('posts', 0);
    }

    public function testFactoriesAndDatabaseAssertions(): void
    {
        $this->app->db()->schema()->create('widgets', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->boolean('active')->default(true);
        });

        $widget = WidgetFactory::new()->state(['name' => 'pinned'])->create();
        self::assertInstanceOf(Widget::class, $widget);
        self::assertTrue($widget->exists);

        $this->assertDatabaseHas('widgets', ['id' => $widget->getKey(), 'name' => 'pinned']);
        $this->assertDatabaseMissing('widgets', ['name' => 'other']);
        $this->assertDatabaseCount('widgets', 1);

        $made = WidgetFactory::new()->make(['name' => 'unsaved']);
        self::assertFalse($made->exists);
        self::assertSame('unsaved', $made->getAttribute('name'));

        $many = WidgetFactory::new()->count(3)->createMany();
        self::assertCount(3, $many);
        $this->assertDatabaseCount('widgets', 4);
    }
}

final class Widget extends Model
{
    protected string $table = 'widgets';

    protected bool $timestamps = false;

    /** @var list<string> */
    protected array $fillable = ['name', 'active'];

    /** @var array<string, string> */
    protected array $casts = ['active' => 'bool'];
}

final class WidgetFactory extends Factory
{
    protected string $model = Widget::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['name' => 'widget', 'active' => true];
    }
}
