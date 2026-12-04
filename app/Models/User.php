<?php

declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;
use Laravel\Brainfuck\Auth\Authenticatable;
use Laravel\Brainfuck\Auth\CanResetPassword;
use Laravel\Brainfuck\Auth\MustVerifyEmail;
use Laravel\Brainfuck\Database\Model;
use Laravel\Brainfuck\Notifications\Notifiable;
use RuntimeException;

final class User extends Model implements Authenticatable, CanResetPassword, MustVerifyEmail
{
    use Notifiable;

    protected string $table = 'users';

    /** @var list<string> */
    protected array $fillable = ['name', 'email', 'password', 'email_verified_at'];

    /** @var list<string> */
    protected array $hidden = ['password', 'remember_token'];

    /** @var array<string, string> */
    protected array $casts = [
        'email_verified_at' => 'datetime',
    ];

    public function getAuthIdentifierName(): string
    {
        return $this->getKeyName();
    }

    public function getAuthIdentifier(): int|string
    {
        $id = $this->getKey();

        if (! is_int($id) && ! is_string($id)) {
            throw new RuntimeException('The user has no identifier.');
        }

        return $id;
    }

    public function getAuthPassword(): string
    {
        $password = $this->getAttribute('password');

        return is_string($password) ? $password : '';
    }

    public function getAuthPasswordName(): string
    {
        return 'password';
    }

    public function getRememberToken(): ?string
    {
        $token = $this->getAttribute('remember_token');

        return is_string($token) ? $token : null;
    }

    public function setRememberToken(?string $token): void
    {
        $this->setAttribute('remember_token', $token);
    }

    public function getRememberTokenName(): string
    {
        return 'remember_token';
    }

    public function getEmailForPasswordReset(): string
    {
        return (string) $this->getAttribute('email');
    }

    public function hasVerifiedEmail(): bool
    {
        return $this->getAttribute('email_verified_at') !== null;
    }

    public function markEmailAsVerified(): void
    {
        $this->setAttribute('email_verified_at', new DateTimeImmutable());
        $this->save();
    }

    public function getEmailForVerification(): string
    {
        return (string) $this->getAttribute('email');
    }
}
