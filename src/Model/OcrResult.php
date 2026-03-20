<?php

declare(strict_types=1);

namespace GermanOcr\SymfonyBundle\Model;

class OcrResult
{
    public function __construct(
        private readonly string $text,
        private readonly ?string $modelUsed = null,
        private readonly ?int $processingTimeMs = null,
        private readonly array $pages = [],
        private readonly array $fields = [],
        private readonly ?float $confidence = null,
    ) {
    }

    public static function fromArray(array $data): self
    {
        return new self(
            text: $data['text'] ?? '',
            modelUsed: $data['model_used'] ?? null,
            processingTimeMs: isset($data['processing_time_ms']) ? (int) $data['processing_time_ms'] : null,
            pages: $data['pages'] ?? [],
            fields: $data['fields'] ?? [],
            confidence: isset($data['confidence']) ? (float) $data['confidence'] : null,
        );
    }

    public function getText(): string
    {
        return $this->text;
    }

    public function getModelUsed(): ?string
    {
        return $this->modelUsed;
    }

    public function getProcessingTimeMs(): ?int
    {
        return $this->processingTimeMs;
    }

    public function getPages(): array
    {
        return $this->pages;
    }

    public function getFields(): array
    {
        return $this->fields;
    }

    public function getConfidence(): ?float
    {
        return $this->confidence;
    }

    /**
     * Get a specific extracted field value by key.
     */
    public function getField(string $key, mixed $default = null): mixed
    {
        return $this->fields[$key] ?? $default;
    }

    /**
     * Check if a specific field was extracted.
     */
    public function hasField(string $key): bool
    {
        return \array_key_exists($key, $this->fields);
    }

    public function toArray(): array
    {
        return [
            'text' => $this->text,
            'model_used' => $this->modelUsed,
            'processing_time_ms' => $this->processingTimeMs,
            'pages' => $this->pages,
            'fields' => $this->fields,
            'confidence' => $this->confidence,
        ];
    }
}
