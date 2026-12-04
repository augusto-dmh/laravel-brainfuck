<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Tests\Unit;

use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Http\Request;
use Laravel\Brainfuck\Http\Response;
use Laravel\Brainfuck\Session\Store;
use Laravel\Brainfuck\Support\Facades\Facade;
use Laravel\Brainfuck\Validation\ValidationException;
use Laravel\Brainfuck\Validation\Validator;
use PHPUnit\Framework\TestCase;

final class ValidatorTest extends TestCase
{
    private string $basePath = '';

    protected function tearDown(): void
    {
        Facade::flush();
        Application::flush();

        if ($this->basePath !== '') {
            $this->deleteDirectory($this->basePath);
            $this->basePath = '';
        }
    }

    public function testBasicRulesPass(): void
    {
        $validator = Validator::make([
            'name' => 'Augusto',
            'email' => 'augusto@example.com',
            'age' => '38',
            'active' => '1',
            'bio' => 'Tape enthusiast',
            'website' => 'https://example.com',
            'slug' => 'laravel-brainfuck',
            'born' => '1988-04-12',
            'code' => 'ABC-123',
        ], [
            'name' => 'required|string|min:3|max:40',
            'email' => 'required|email',
            'age' => 'required|integer|between:18,120',
            'active' => 'boolean',
            'bio' => 'nullable|string',
            'website' => 'url',
            'slug' => 'alpha_dash',
            'born' => 'date',
            'code' => ['regex:/^[A-Z]{3}-\d{3}$/'],
        ]);

        self::assertTrue($validator->passes());
        self::assertSame([], $validator->errors());
        self::assertSame('Augusto', $validator->validated()['name']);
    }

    public function testFailuresAreCollectedPerField(): void
    {
        $validator = Validator::make([
            'name' => 'A',
            'email' => 'not-an-email',
            'age' => '12',
            'password' => 'short',
            'password_confirmation' => 'different',
            'role' => 'root',
            'terms' => 'no',
        ], [
            'name' => 'required|min:3',
            'email' => 'required|email',
            'age' => 'integer|between:18,120',
            'password' => 'required|min:8|confirmed',
            'role' => 'in:admin,editor',
            'terms' => 'accepted',
        ]);

        self::assertTrue($validator->fails());
        self::assertSame('The name field must be at least 3.', $validator->first('name'));
        self::assertSame('The email field must be a valid email address.', $validator->first('email'));
        self::assertSame('The age field must be between 18 and 120.', $validator->first('age'));
        self::assertSame('The password field must be at least 8.', $validator->first('password'));
        self::assertSame('The selected role is invalid.', $validator->first('role'));
        self::assertSame('The terms field must be accepted.', $validator->first('terms'));
    }

    public function testRequiredRejectsMissingAndEmptyValues(): void
    {
        $missing = Validator::make([], ['name' => 'required']);
        self::assertTrue($missing->fails());

        $empty = Validator::make(['name' => ''], ['name' => 'required']);
        self::assertTrue($empty->fails());

        $zero = Validator::make(['count' => '0'], ['count' => 'required|integer']);
        self::assertTrue($zero->passes());
    }

    public function testOptionalFieldsAreSkippedWhenEmpty(): void
    {
        $validator = Validator::make(['bio' => ''], ['bio' => 'email|min:10']);

        self::assertTrue($validator->passes());
    }

    public function testNullableAndSometimes(): void
    {
        $nullable = Validator::make(['bio' => null], ['bio' => 'nullable|string|min:10']);
        self::assertTrue($nullable->passes());

        $sometimes = Validator::make([], ['bio' => 'sometimes|required|string']);
        self::assertTrue($sometimes->passes());

        $sometimesPresent = Validator::make(['bio' => ''], ['bio' => 'sometimes|required|string']);
        self::assertTrue($sometimesPresent->fails());
    }

    public function testStringLengthUsesCharactersNotBytes(): void
    {
        $validator = Validator::make(['name' => 'João'], ['name' => 'size:4']);

        self::assertTrue($validator->passes());
    }

    public function testSameDifferentAndIn(): void
    {
        $validator = Validator::make([
            'password' => 'secret',
            'password_again' => 'secret',
            'other' => 'different',
            'role' => 'editor',
        ], [
            'password' => 'same:password_again',
            'other' => 'different:password',
            'role' => 'in:admin,editor',
        ]);

        self::assertTrue($validator->passes());
    }

    public function testMainBooleanAndNumericVariants(): void
    {
        $validator = Validator::make([
            'one' => true,
            'zero' => '0',
            'yes' => 'yes',
            'json' => '{"tape":true}',
            'ip' => '127.0.0.1',
            'uuid' => '123e4567-e89b-12d3-a456-426614174000',
        ], [
            'one' => 'boolean',
            'zero' => 'boolean',
            'yes' => 'accepted',
            'json' => 'json',
            'ip' => 'ip',
            'uuid' => 'uuid',
        ]);

        self::assertTrue($validator->passes());
    }

    public function testCustomMessagesUseAttributePlaceholders(): void
    {
        $validator = Validator::make(['first_name' => ''], ['first_name' => 'required'], [
            'first_name.required' => 'We need your :attribute.',
        ]);

        self::assertSame('We need your first name.', $validator->first('first_name'));
    }

    public function testValidateThrowsWithErrorsAndInput(): void
    {
        try {
            Validator::make(['email' => 'nope'], ['email' => 'email'])->validate();
            self::fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            self::assertSame(['email' => ['The email field must be a valid email address.']], $exception->errors());
            self::assertSame(['email' => 'nope'], $exception->input());
        }
    }

    public function testValidatedReturnsOnlyRuleFieldsThatArePresent(): void
    {
        $validator = Validator::make(
            ['name' => 'Augusto', 'ignored' => 'value'],
            ['name' => 'string', 'email' => 'email'],
        );

        self::assertSame(['name' => 'Augusto'], $validator->validated());
    }

    public function testRequestValidateUsesTheBody(): void
    {
        $request = Request::create(
            'POST',
            '/register',
            ['Content-Type' => 'application/x-www-form-urlencoded'],
            'name=Augusto&email=augusto%40example.com',
        );

        $validated = $request->validate([
            'name' => 'required|string',
            'email' => 'required|email',
        ]);

        self::assertSame('Augusto', $validated['name']);
    }

    public function testValidationExceptionRedirectsWithFlashedErrors(): void
    {
        $request = Request::create('POST', '/register', ['Referer' => 'http://localhost/register'], '');
        $session = new Store(bin2hex(random_bytes(20)));
        $request->setSession($session);

        $exception = new ValidationException(['email' => ['Email is required.']], ['name' => 'Augusto']);
        $response = $exception->render($request);

        self::assertSame(302, $response->status());
        self::assertSame('http://localhost/register', $response->header('Location'));
        self::assertSame(['email' => ['Email is required.']], $session->errors());
        self::assertSame('Augusto', $session->oldInput()['name'] ?? null);
    }

    public function testValidationExceptionReturnsJsonForApiRequests(): void
    {
        $request = Request::create('POST', '/api/register', ['Accept' => 'application/json'], '');
        $response = (new ValidationException(['email' => ['Email is required.']]))->render($request);

        self::assertSame(422, $response->status());
        self::assertSame('application/json', $response->header('Content-Type'));

        $payload = json_decode($response->body(), true);
        self::assertIsArray($payload);
        self::assertSame('Email is required.', $payload['errors']['email'][0] ?? null);
    }

    public function testUniqueAndExistsQueryTheDatabase(): void
    {
        $this->bootDatabase();

        app()->db()->table('users')->insert(['email' => 'taken@example.com']);
        $id = app()->db()->table('users')->insertGetId(['email' => 'other@example.com']);

        self::assertTrue(Validator::make(['email' => 'free@example.com'], ['email' => 'unique:users,email'])->passes());
        self::assertTrue(Validator::make(['email' => 'taken@example.com'], ['email' => 'unique:users,email'])->fails());
        self::assertTrue(Validator::make(['email' => 'other@example.com'], ['email' => 'unique:users,email,'.$id])->passes());
        self::assertTrue(Validator::make(['email' => 'taken@example.com'], ['email' => 'unique:users,email,'.$id])->fails());

        self::assertTrue(Validator::make(['user_id' => $id], ['user_id' => 'exists:users,id'])->passes());
        self::assertTrue(Validator::make(['user_id' => 9999], ['user_id' => 'exists:users,id'])->fails());
    }

    private function bootDatabase(): void
    {
        $this->basePath = sys_get_temp_dir().'/bf-validation-'.bin2hex(random_bytes(4));
        mkdir($this->basePath.'/database', 0777, true);

        new Application($this->basePath);

        app()->db()->schema()->create('users', function (\Laravel\Brainfuck\Database\Schema\Blueprint $table): void {
            $table->id();
            $table->string('email');
        });
    }

    private function deleteDirectory(string $path): void
    {
        $items = scandir($path);

        if ($items === false) {
            return;
        }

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
