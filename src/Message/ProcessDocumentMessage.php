<?php

declare(strict_types=1);

namespace GermanOcr\SymfonyBundle\Message;

class ProcessDocumentMessage
{
    public function __construct(
        private readonly string $filePath,
        private readonly ?string $model = null,
        private readonly ?string $prompt = null,
        private readonly ?string $outputFormat = null,
        private readonly array $metadata = [],
    ) {
    }

    public function getFilePath(): string
    {
        return $this->filePath;
    }

    public function getModel(): ?string
    {
        return $this->model;
    }

    public function getPrompt(): ?string
    {
        return $this->prompt;
    }

    public function getOutputFormat(): ?string
    {
        return $this->outputFormat;
    }

    public function getMetadata(): array
    {
        return $this->metadata;
    }
}
