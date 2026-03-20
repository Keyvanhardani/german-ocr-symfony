<?php

declare(strict_types=1);

namespace GermanOcr\SymfonyBundle\Model;

class OcrJob
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';

    public function __construct(
        private readonly string $jobId,
        private readonly string $status,
        private readonly ?OcrResult $result = null,
        private readonly ?string $error = null,
        private readonly ?string $createdAt = null,
        private readonly ?int $progress = null,
    ) {
    }

    /**
     * Create from API response data.
     *
     * Handles both 202 async responses (job_id + status) and
     * 200 immediate responses (text + model_used + processing_time_ms).
     */
    public static function fromArray(array $data): self
    {
        $result = null;

        // If the response contains 'result' as a nested object (job status response)
        if (isset($data['result']) && \is_array($data['result'])) {
            $result = OcrResult::fromArray($data['result']);
        }
        // If the response is a direct 200 result (text + model_used at top level)
        elseif (isset($data['text'])) {
            $result = OcrResult::fromArray($data);
        }

        return new self(
            jobId: $data['job_id'] ?? '',
            status: $data['status'] ?? ($result !== null ? self::STATUS_COMPLETED : self::STATUS_PENDING),
            result: $result,
            error: $data['error'] ?? null,
            createdAt: $data['created_at'] ?? null,
            progress: isset($data['progress']) ? (int) $data['progress'] : null,
        );
    }

    public function getJobId(): string
    {
        return $this->jobId;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getResult(): ?OcrResult
    {
        return $this->result;
    }

    public function getError(): ?string
    {
        return $this->error;
    }

    public function getCreatedAt(): ?string
    {
        return $this->createdAt;
    }

    public function getProgress(): ?int
    {
        return $this->progress;
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    public function isFailed(): bool
    {
        return $this->status === self::STATUS_FAILED;
    }

    public function isPending(): bool
    {
        return \in_array($this->status, [self::STATUS_PENDING, self::STATUS_PROCESSING], true);
    }

    public function toArray(): array
    {
        return [
            'job_id' => $this->jobId,
            'status' => $this->status,
            'result' => $this->result?->toArray(),
            'error' => $this->error,
            'created_at' => $this->createdAt,
            'progress' => $this->progress,
        ];
    }
}
