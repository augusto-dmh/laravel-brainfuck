<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Auth\Social\Providers;

use Laravel\Brainfuck\Auth\Social\AbstractProvider;
use Laravel\Brainfuck\Auth\Social\SocialUser;

/**
 * Google OAuth 2.0 / OpenID Connect driver.
 */
final class GoogleProvider extends AbstractProvider
{
    public function name(): string
    {
        return 'google';
    }

    protected function authorizeEndpoint(): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth';
    }

    protected function tokenEndpoint(): string
    {
        return 'https://oauth2.googleapis.com/token';
    }

    protected function userEndpoint(): string
    {
        return 'https://www.googleapis.com/oauth2/v3/userinfo';
    }

    protected function scopes(): array
    {
        return ['openid', 'email', 'profile'];
    }

    protected function mapUser(array $data): SocialUser
    {
        $id = $data['sub'] ?? '';
        $email = isset($data['email']) && is_string($data['email']) ? $data['email'] : '';
        $name = isset($data['name']) && is_string($data['name']) ? $data['name'] : $email;
        $nickname = $email === '' ? $name : explode('@', $email)[0];

        return new SocialUser(
            id: is_scalar($id) ? (string) $id : '',
            nickname: $nickname,
            name: $name,
            email: $email,
            avatar: isset($data['picture']) && is_string($data['picture']) ? $data['picture'] : null,
            raw: $data,
        );
    }
}
