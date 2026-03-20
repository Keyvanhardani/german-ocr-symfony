<?php

declare(strict_types=1);

namespace GermanOcr\SymfonyBundle\Exception;

class GermanOcrException extends \RuntimeException
{
    public function __construct(
        string $message = '',
        int $code = 0,
        ?\Throwable $previous = null,
        private readonly ?string $apiErrorCode = null,
        private readonly ?array $apiResponse = null,
    ) {
        parent::__construct($message, $code, $previous);
    }

    public function getApiErrorCode(): ?string
    {
        return $this->apiErrorCode;
    }

    public function getApiResponse(): ?array
    {
        return $this->apiResponse;
    }
}
