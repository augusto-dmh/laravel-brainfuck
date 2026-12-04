<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Auth\Social;

use RuntimeException;

/**
 * A provider-independent user profile returned by an OAuth driver.
 */
final class SocialUser
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly string $id,
        public readonly string $nickname,
        public readonly string $name,
        public readonly string $email,
        public readonly ?string $avatar = null,
        public readonly array $raw = [],
    ) {
    }

    public function withEmail(string $email): self
    {
        return new self($this->id, $this->nickname, $this->name, $email, $this->avatar, $this->raw);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'nickname' => $this->nickname,
            'name' => $this->name,
            'email' => $this->email,
            'avatar' => $this->avatar,
        ];
    }
}
