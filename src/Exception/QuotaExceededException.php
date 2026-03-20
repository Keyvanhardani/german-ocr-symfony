<?php

declare(strict_types=1);

namespace GermanOcr\SymfonyBundle\Exception;

class QuotaExceededException extends GermanOcrException
{
    public function __construct(
        string $message = 'API quota exceeded. Please upgrade your plan or wait for the quota to reset.',
        ?\Throwable $previous = null,
        private readonly ?string $resetAt = null,
    ) {
        parent::__construct($message, 429, $previous);
    }

    public function getResetAt(): ?string
    {
        return $this->resetAt;
    }
}
