<?php

declare(strict_types=1);

namespace GermanOcr\SymfonyBundle\Message;

use GermanOcr\SymfonyBundle\Client\GermanOcrClient;
use GermanOcr\SymfonyBundle\Event\OcrCompletedEvent;
use GermanOcr\SymfonyBundle\Event\OcrFailedEvent;
use GermanOcr\SymfonyBundle\Exception\GermanOcrException;
use GermanOcr\SymfonyBundle\Model\OcrJob;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

#[AsMessageHandler]
class ProcessDocumentHandler
{
    public function __construct(
        private readonly GermanOcrClient $client,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public function __invoke(ProcessDocumentMessage $message): void
    {
        $filePath = $message->getFilePath();

        $this->logger?->info('Processing document via German-OCR.', [
            'file' => $filePath,
            'model' => $message->getModel(),
            'prompt' => $message->getPrompt(),
            'output_format' => $message->getOutputFormat(),
        ]);

        try {
            $job = $this->client->analyzeAndWait(
                $filePath,
                $message->getModel(),
                $message->getPrompt(),
                $message->getOutputFormat(),
            );

            if ($job->isFailed()) {
                $this->logger?->error('German-OCR job failed.', [
                    'job_id' => $job->getJobId(),
                    'error' => $job->getError(),
                ]);

                $this->eventDispatcher->dispatch(
                    new OcrFailedEvent($job, $filePath),
                    OcrFailedEvent::NAME,
                );

                return;
            }

            $this->logger?->info('German-OCR job completed.', [
                'job_id' => $job->getJobId(),
                'model_used' => $job->getResult()?->getModelUsed(),
                'processing_time_ms' => $job->getResult()?->getProcessingTimeMs(),
            ]);

            $this->eventDispatcher->dispatch(
                new OcrCompletedEvent($job, $filePath),
                OcrCompletedEvent::NAME,
            );
        } catch (GermanOcrException $e) {
            $this->logger?->error('German-OCR processing error.', [
                'file' => $filePath,
                'error' => $e->getMessage(),
            ]);

            $failedJob = new OcrJob(
                jobId: '',
                status: OcrJob::STATUS_FAILED,
                error: $e->getMessage(),
            );

            $this->eventDispatcher->dispatch(
                new OcrFailedEvent($failedJob, $filePath, $e),
                OcrFailedEvent::NAME,
            );

            throw $e;
        }
    }
}
