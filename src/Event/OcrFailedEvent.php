<?php

declare(strict_types=1);

namespace GermanOcr\SymfonyBundle\Event;

use GermanOcr\SymfonyBundle\Model\OcrJob;
use Symfony\Contracts\EventDispatcher\Event;

class OcrFailedEvent extends Event
{
    public const NAME = 'german_ocr.failed';

    public function __construct(
        private readonly OcrJob $job,
        private readonly ?string $filePath = null,
        private readonly ?\Throwable $exception = null,
    ) {
    }

    public function getJob(): OcrJob
    {
        return $this->job;
    }

    public function getFilePath(): ?string
    {
        return $this->filePath;
    }

    public function getException(): ?\Throwable
    {
        return $this->exception;
    }
}
