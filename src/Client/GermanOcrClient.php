<?php

declare(strict_types=1);

namespace GermanOcr\SymfonyBundle\Client;

use GermanOcr\SymfonyBundle\DependencyInjection\Configuration;
use GermanOcr\SymfonyBundle\Exception\AuthenticationException;
use GermanOcr\SymfonyBundle\Exception\GermanOcrException;
use GermanOcr\SymfonyBundle\Exception\QuotaExceededException;
use GermanOcr\SymfonyBundle\Model\OcrJob;
use GermanOcr\SymfonyBundle\Model\OcrResult;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Mime\Part\Multipart\FormDataPart;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

class GermanOcrClient
{
    private readonly string $authToken;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly string $apiKey,
        private readonly string $apiSecret,
        private readonly string $baseUrl = 'https://api.german-ocr.de',
        private readonly string $defaultModel = 'german-ocr',
        private readonly string $defaultOutputFormat = 'json',
        private readonly int $pollingInterval = 1000,
        private readonly int $pollingTimeout = 120000,
    ) {
        $this->authToken = sprintf('%s:%s', $this->apiKey, $this->apiSecret);
    }

    /**
     * Submit a document for OCR analysis.
     *
     * Handles both synchronous (200) and asynchronous (202) API responses.
     * - 200: Returns an OcrJob with status=completed and the result immediately.
     * - 202: Returns an OcrJob with status=pending and a job_id for polling.
     *
     * @param string       $filePath     Absolute path to the file to analyze
     * @param string|null  $model        OCR model (null = default_model from config)
     * @param string|null  $prompt       Optional prompt/instruction for the model
     * @param string|null  $outputFormat Output format: json, markdown, text, n8n
     */
    public function analyze(
        string $filePath,
        ?string $model = null,
        ?string $prompt = null,
        ?string $outputFormat = null,
    ): OcrJob {
        if (!file_exists($filePath)) {
            throw new GermanOcrException(sprintf('File not found: %s', $filePath));
        }

        $model ??= $this->defaultModel;
        $outputFormat ??= $this->defaultOutputFormat;

        $fields = [
            'file' => DataPart::fromPath($filePath),
            'model' => $model,
            'output_format' => $outputFormat,
        ];

        if ($prompt !== null) {
            $fields['prompt'] = $prompt;
        }

        $formData = new FormDataPart($fields);

        $response = $this->httpClient->request('POST', $this->versionedUrl('/analyze', $model), [
            'headers' => array_merge(
                $this->authHeaders(),
                $formData->getPreparedHeaders()->toArray(),
            ),
            'body' => $formData->bodyToString(),
        ]);

        $statusCode = $response->getStatusCode();

        if ($statusCode === 200 || $statusCode === 202) {
            $data = $response->toArray();
            return OcrJob::fromArray($data);
        }

        // Let handleResponse deal with errors
        $this->handleErrorResponse($response);

        // Unreachable, but satisfies static analysis
        throw new GermanOcrException('Unexpected response');
    }

    /**
     * Submit a document and poll until completion or timeout.
     *
     * If the API returns a synchronous 200 response, returns immediately.
     *
     * @param string      $filePath     Absolute path to the file
     * @param string|null $model        OCR model to use
     * @param string|null $prompt       Optional prompt/instruction
     * @param string|null $outputFormat Output format
     */
    public function analyzeAndWait(
        string $filePath,
        ?string $model = null,
        ?string $prompt = null,
        ?string $outputFormat = null,
    ): OcrJob {
        $job = $this->analyze($filePath, $model, $prompt, $outputFormat);

        // If the API returned a synchronous 200 response, the job is already completed
        if ($job->isCompleted() || $job->isFailed()) {
            return $job;
        }

        return $this->waitForJob($job->getJobId(), $model);
    }

    /**
     * Get the current status and result of an OCR job.
     *
     * @param string      $jobId Job ID to query
     * @param string|null $model Model used (needed to select v1/v2 endpoint)
     */
    public function getJob(string $jobId, ?string $model = null): OcrJob
    {
        $response = $this->httpClient->request('GET', $this->versionedUrl("/jobs/{$jobId}", $model), [
            'headers' => $this->authHeaders(),
        ]);

        $data = $this->handleResponse($response);

        return OcrJob::fromArray($data);
    }

    /**
     * Cancel a pending or processing job.
     *
     * @param string      $jobId Job ID to cancel
     * @param string|null $model Model used (needed to select v1/v2 endpoint)
     */
    public function cancelJob(string $jobId, ?string $model = null): array
    {
        $response = $this->httpClient->request('DELETE', $this->versionedUrl("/jobs/{$jobId}", $model), [
            'headers' => $this->authHeaders(),
        ]);

        return $this->handleResponse($response);
    }

    /**
     * Poll a job until it completes or fails, respecting the configured timeout.
     *
     * @param string      $jobId Job ID to poll
     * @param string|null $model Model used (needed to select v1/v2 endpoint)
     */
    public function waitForJob(string $jobId, ?string $model = null): OcrJob
    {
        $startTime = hrtime(true);
        $timeoutNs = $this->pollingTimeout * 1_000_000; // ms to ns
        $intervalUs = $this->pollingInterval * 1000; // ms to us

        while (true) {
            $job = $this->getJob($jobId, $model);

            if ($job->isCompleted() || $job->isFailed()) {
                return $job;
            }

            $elapsed = hrtime(true) - $startTime;
            if ($elapsed >= $timeoutNs) {
                throw new GermanOcrException(
                    sprintf('Polling timeout after %d ms for job %s', $this->pollingTimeout, $jobId),
                );
            }

            usleep($intervalUs);
        }
    }

    /**
     * Shortcut: analyze a document as an invoice and extract structured fields.
     *
     * Uses german-ocr-ultra by default for high-accuracy field extraction.
     */
    public function extractInvoice(string $filePath, ?string $model = null, ?string $prompt = null): OcrResult
    {
        $job = $this->analyzeAndWait($filePath, $model ?? 'german-ocr-ultra', $prompt, 'json');

        if ($job->isFailed()) {
            throw new GermanOcrException(
                sprintf('Invoice extraction failed: %s', $job->getError() ?? 'Unknown error'),
            );
        }

        return $job->getResult() ?? throw new GermanOcrException('Job completed but no result returned.');
    }

    /**
     * Anonymize a document using the privacy-shield model.
     *
     * Detects and redacts personal data (names, addresses, IBANs, etc.).
     */
    public function anonymize(string $filePath): OcrResult
    {
        $job = $this->analyzeAndWait($filePath, 'privacy-shield');

        if ($job->isFailed()) {
            throw new GermanOcrException(
                sprintf('Anonymization failed: %s', $job->getError() ?? 'Unknown error'),
            );
        }

        return $job->getResult() ?? throw new GermanOcrException('Job completed but no result returned.');
    }

    /**
     * Get the current account balance.
     *
     * @return array Account balance information
     */
    public function balance(): array
    {
        $response = $this->httpClient->request('GET', $this->url('/v1/balance'), [
            'headers' => $this->authHeaders(),
        ]);

        return $this->handleResponse($response);
    }

    /**
     * Get API usage statistics.
     *
     * @return array Usage data
     */
    public function usage(): array
    {
        $response = $this->httpClient->request('GET', $this->url('/v1/usage'), [
            'headers' => $this->authHeaders(),
        ]);

        return $this->handleResponse($response);
    }

    /**
     * Build a full URL from a path (no version prefix).
     */
    private function url(string $path): string
    {
        return rtrim($this->baseUrl, '/') . '/' . ltrim($path, '/');
    }

    /**
     * Build a versioned URL, automatically selecting /v1/ or /v2/ based on the model.
     */
    private function versionedUrl(string $path, ?string $model = null): string
    {
        $version = $this->isV2Model($model) ? 'v2' : 'v1';

        return rtrim($this->baseUrl, '/') . '/' . $version . '/' . ltrim($path, '/');
    }

    /**
     * Determine if a model requires the v2 API.
     */
    private function isV2Model(?string $model): bool
    {
        if ($model === null) {
            return \in_array($this->defaultModel, Configuration::V2_MODELS, true);
        }

        return \in_array($model, Configuration::V2_MODELS, true);
    }

    private function authHeaders(): array
    {
        return [
            'Authorization' => sprintf('Bearer %s', $this->authToken),
        ];
    }

    /**
     * Handle a successful API response (2xx).
     */
    private function handleResponse(ResponseInterface $response): array
    {
        $statusCode = $response->getStatusCode();

        if ($statusCode >= 200 && $statusCode < 300) {
            return $response->toArray();
        }

        $this->handleErrorResponse($response);

        // Unreachable
        throw new GermanOcrException('Unexpected response');
    }

    /**
     * Handle API error responses, mapping HTTP status codes to typed exceptions.
     *
     * @throws AuthenticationException
     * @throws QuotaExceededException
     * @throws GermanOcrException
     */
    private function handleErrorResponse(ResponseInterface $response): never
    {
        $statusCode = $response->getStatusCode();

        $body = [];
        try {
            $body = $response->toArray(false);
        } catch (\Throwable) {
            // Response may not be JSON
        }

        $message = $body['error'] ?? $body['message'] ?? sprintf('API request failed with status %d', $statusCode);

        match ($statusCode) {
            401, 403 => throw new AuthenticationException((string) $message),
            429 => throw new QuotaExceededException(
                (string) $message,
                null,
                $body['reset_at'] ?? null,
            ),
            default => throw new GermanOcrException(
                (string) $message,
                $statusCode,
                null,
                $body['code'] ?? null,
                $body,
            ),
        };
    }
}
