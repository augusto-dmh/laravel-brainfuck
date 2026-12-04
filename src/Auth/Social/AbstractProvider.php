<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Auth\Social;

use Laravel\Brainfuck\Http\Client\Client;

/**
 * Shared OAuth 2.0 authorization-code flow.
 */
abstract class AbstractProvider implements Provider
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        protected readonly Client $http,
        protected readonly array $config,
    ) {
    }

    abstract protected function authorizeEndpoint(): string;

    abstract protected function tokenEndpoint(): string;

    abstract protected function userEndpoint(): string;

    /**
     * @return list<string>
     */
    abstract protected function scopes(): array;

    /**
     * @param  array<string, mixed>  $data
     */
    abstract protected function mapUser(array $data): SocialUser;

    public function configured(): bool
    {
        return $this->clientId() !== ''
            && $this->clientSecret() !== ''
            && $this->redirectUri() !== '';
    }

    public function redirectUrl(string $state = ''): string
    {
        if (! $this->configured()) {
            throw new SocialAuthenticationException("The [{$this->name()}] social driver is not configured.");
        }

        $parameters = [
            'client_id' => $this->clientId(),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => implode(' ', $this->scopes()),
        ];

        if ($state !== '') {
            $parameters['state'] = $state;
        }

        return $this->authorizeEndpoint().'?'.http_build_query($parameters, '', '&', PHP_QUERY_RFC3986);
    }

    public function userFromCode(string $code): SocialUser
    {
        if (! $this->configured()) {
            throw new SocialAuthenticationException("The [{$this->name()}] social driver is not configured.");
        }

        $response = $this->http
            ->post($this->tokenEndpoint())
            ->withHeader('Accept', 'application/json')
            ->asForm([
                'grant_type' => 'authorization_code',
                'code' => $code,
                'client_id' => $this->clientId(),
                'client_secret' => $this->clientSecret(),
                'redirect_uri' => $this->redirectUri(),
            ])
            ->send();

        $response->throw();
        $payload = $response->json();

        if (isset($payload['error'])) {
            $description = $payload['error_description'] ?? $payload['error'];

            throw new SocialAuthenticationException(
                "The [{$this->name()}] driver rejected the authorization code: ".(is_string($description) ? $description : 'unknown error').'.',
            );
        }

        $token = $payload['access_token'] ?? null;

        if (! is_string($token) || $token === '') {
            throw new SocialAuthenticationException("The [{$this->name()}] driver returned no access token.");
        }

        return $this->userFromToken($token);
    }

    public function userFromToken(string $token): SocialUser
    {
        $response = $this->http
            ->get($this->userEndpoint())
            ->withToken($token)
            ->withHeader('Accept', 'application/json')
            ->send();

        $response->throw();

        return $this->mapUser($response->json());
    }

    protected function clientId(): string
    {
        $value = $this->config['client_id'] ?? '';

        return is_string($value) ? $value : '';
    }

    protected function clientSecret(): string
    {
        $value = $this->config['client_secret'] ?? '';

        return is_string($value) ? $value : '';
    }

    protected function redirectUri(): string
    {
        $value = $this->config['redirect'] ?? '';

        return is_string($value) ? $value : '';
    }
}
