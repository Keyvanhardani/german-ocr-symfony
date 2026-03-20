<?php

declare(strict_types=1);

namespace GermanOcr\SymfonyBundle\Exception;

class AuthenticationException extends GermanOcrException
{
    public function __construct(string $message = 'Authentication failed. Check your API key and secret.', ?\Throwable $previous = null)
    {
        parent::__construct($message, 401, $previous);
    }
}
