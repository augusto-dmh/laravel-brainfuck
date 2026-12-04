<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Auth\Social\Providers;

use Laravel\Brainfuck\Auth\Social\AbstractProvider;
use Laravel\Brainfuck\Auth\Social\SocialAuthenticationException;
use Laravel\Brainfuck\Auth\Social\SocialUser;

/**
 * GitHub OAuth 2.0 driver.
 */
final class GithubProvider extends AbstractProvider
{
    public function name(): string
    {
        return 'github';
    }

    protected function authorizeEndpoint(): string
    {
        return 'https://github.com/login/oauth/authorize';
    }

    protected function tokenEndpoint(): string
    {
        return 'https://github.com/login/oauth/access_token';
    }

    protected function userEndpoint(): string
    {
        return 'https://api.github.com/user';
    }

    protected function scopes(): array
    {
        return ['read:user', 'user:email'];
    }

    public function userFromToken(string $token): SocialUser
    {
        $user = parent::userFromToken($token);

        if ($user->email !== '') {
            return $user;
        }

        $response = $this->http
            ->get('https://api.github.com/user/emails')
            ->withToken($token)
            ->withHeader('Accept', 'application/json')
            ->send();

        $response->throw();
        $email = $this->pickEmail($response->json());

        if ($email === '') {
            throw new SocialAuthenticationException('The GitHub account has no verified email address.');
        }

        return $user->withEmail($email);
    }

    protected function mapUser(array $data): SocialUser
    {
        $login = isset($data['login']) && is_string($data['login']) ? $data['login'] : '';
        $id = $data['id'] ?? $login;

        return new SocialUser(
            id: is_scalar($id) ? (string) $id : '',
            nickname: $login,
            name: isset($data['name']) && is_string($data['name']) && $data['name'] !== '' ? $data['name'] : $login,
            email: isset($data['email']) && is_string($data['email']) ? $data['email'] : '',
            avatar: isset($data['avatar_url']) && is_string($data['avatar_url']) ? $data['avatar_url'] : null,
            raw: $data,
        );
    }

    /**
     * @param  array<string, mixed>  $emails
     */
    private function pickEmail(array $emails): string
    {
        $fallback = '';

        foreach ($emails as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $address = $entry['email'] ?? null;

            if (! is_string($address) || $address === '' || ($entry['verified'] ?? false) !== true) {
                continue;
            }

            if (($entry['primary'] ?? false) === true) {
                return $address;
            }

            $fallback = $fallback === '' ? $address : $fallback;
        }

        return $fallback;
    }
}
