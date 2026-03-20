<?php

declare(strict_types=1);

namespace GermanOcr\SymfonyBundle\Event;

use GermanOcr\SymfonyBundle\Model\OcrJob;
use Symfony\Contracts\EventDispatcher\Event;

class OcrCompletedEvent extends Event
{
    public const NAME = 'german_ocr.completed';

    public function __construct(
        private readonly OcrJob $job,
        private readonly ?string $filePath = null,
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
}
