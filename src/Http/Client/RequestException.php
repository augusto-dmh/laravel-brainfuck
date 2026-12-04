<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Http\Client;

use RuntimeException;

/**
 * Raised when throw() is called on a failed response.
 */
class RequestException extends RuntimeException
{
    public function __construct(private readonly ClientResponse $response, string $message)
    {
        parent::__construct($message, $response->status());
    }

    public function response(): ClientResponse
    {
        return $this->response;
    }
}
