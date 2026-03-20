<?php

declare(strict_types=1);

namespace GermanOcr\SymfonyBundle\Tests\Client;

use GermanOcr\SymfonyBundle\Client\GermanOcrClient;
use GermanOcr\SymfonyBundle\Exception\AuthenticationException;
use GermanOcr\SymfonyBundle\Exception\GermanOcrException;
use GermanOcr\SymfonyBundle\Exception\QuotaExceededException;
use GermanOcr\SymfonyBundle\Model\OcrJob;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class GermanOcrClientTest extends TestCase
{
    private function createClient(array $responses, string $defaultModel = 'german-ocr'): GermanOcrClient
    {
        $httpClient = new MockHttpClient($responses, 'https://api.german-ocr.de');

        return new GermanOcrClient(
            httpClient: $httpClient,
            apiKey: 'gocr_test-key',
            apiSecret: 'test-secret',
            baseUrl: 'https://api.german-ocr.de',
            defaultModel: $defaultModel,
            defaultOutputFormat: 'json',
            pollingInterval: 10,
            pollingTimeout: 500,
        );
    }

    // ---------------------------------------------------------------
    // analyze() — 202 async response
    // ---------------------------------------------------------------

    public function testAnalyzeReturns202PendingJob(): void
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'ocr_test_');
        file_put_contents($tmpFile, 'test content');

        try {
            $client = $this->createClient([
                new MockResponse(json_encode([
                    'job_id' => 'job-123',
                    'status' => 'pending',
                ]), ['http_code' => 202]),
            ]);

            $job = $client->analyze($tmpFile, 'german-ocr');

            $this->assertInstanceOf(OcrJob::class, $job);
            $this->assertSame('job-123', $job->getJobId());
            $this->assertSame('pending', $job->getStatus());
            $this->assertTrue($job->isPending());
        } finally {
            @unlink($tmpFile);
        }
    }

    // ---------------------------------------------------------------
    // analyze() — 200 synchronous response
    // ---------------------------------------------------------------

    public function testAnalyzeReturns200ImmediateResult(): void
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'ocr_test_');
        file_put_contents($tmpFile, 'test content');

        try {
            $client = $this->createClient([
                new MockResponse(json_encode([
                    'text' => 'Extracted text here',
                    'model_used' => 'german-ocr',
                    'processing_time_ms' => 1234,
                ]), ['http_code' => 200]),
            ]);

            $job = $client->analyze($tmpFile, 'german-ocr');

            $this->assertInstanceOf(OcrJob::class, $job);
            $this->assertTrue($job->isCompleted());
            $this->assertNotNull($job->getResult());
            $this->assertSame('Extracted text here', $job->getResult()->getText());
            $this->assertSame('german-ocr', $job->getResult()->getModelUsed());
            $this->assertSame(1234, $job->getResult()->getProcessingTimeMs());
        } finally {
            @unlink($tmpFile);
        }
    }

    // ---------------------------------------------------------------
    // analyze() with prompt and output_format
    // ---------------------------------------------------------------

    public function testAnalyzeWithPromptAndOutputFormat(): void
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'ocr_test_');
        file_put_contents($tmpFile, 'invoice content');

        try {
            $client = $this->createClient([
                new MockResponse(json_encode([
                    'text' => '{"invoice_number":"INV-001"}',
                    'model_used' => 'german-ocr-pro',
                    'processing_time_ms' => 2000,
                ]), ['http_code' => 200]),
            ]);

            $job = $client->analyze($tmpFile, 'german-ocr-pro', 'Extract invoice number', 'json');

            $this->assertTrue($job->isCompleted());
            $this->assertSame('german-ocr-pro', $job->getResult()->getModelUsed());
        } finally {
            @unlink($tmpFile);
        }
    }

    // ---------------------------------------------------------------
    // analyze() — file not found
    // ---------------------------------------------------------------

    public function testAnalyzeThrowsOnMissingFile(): void
    {
        $client = $this->createClient([]);

        $this->expectException(GermanOcrException::class);
        $this->expectExceptionMessage('File not found');

        $client->analyze('/nonexistent/file.pdf');
    }

    // ---------------------------------------------------------------
    // v2 routing for german-ocr-max
    // ---------------------------------------------------------------

    public function testAnalyzeUsesV2ForMaxModel(): void
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'ocr_test_');
        file_put_contents($tmpFile, 'test content');

        try {
            $requestedUrl = null;
            $httpClient = new MockHttpClient(function (string $method, string $url) use (&$requestedUrl) {
                $requestedUrl = $url;
                return new MockResponse(json_encode([
                    'job_id' => 'job-v2',
                    'status' => 'pending',
                ]), ['http_code' => 202]);
            }, 'https://api.german-ocr.de');

            $client = new GermanOcrClient(
                httpClient: $httpClient,
                apiKey: 'gocr_test-key',
                apiSecret: 'test-secret',
                baseUrl: 'https://api.german-ocr.de',
                defaultModel: 'german-ocr',
                defaultOutputFormat: 'json',
                pollingInterval: 10,
                pollingTimeout: 500,
            );

            $client->analyze($tmpFile, 'german-ocr-max');

            $this->assertStringContainsString('/v2/analyze', $requestedUrl);
        } finally {
            @unlink($tmpFile);
        }
    }

    public function testAnalyzeUsesV1ForStandardModel(): void
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'ocr_test_');
        file_put_contents($tmpFile, 'test content');

        try {
            $requestedUrl = null;
            $httpClient = new MockHttpClient(function (string $method, string $url) use (&$requestedUrl) {
                $requestedUrl = $url;
                return new MockResponse(json_encode([
                    'text' => 'result',
                    'model_used' => 'german-ocr-ultra',
                    'processing_time_ms' => 500,
                ]), ['http_code' => 200]);
            }, 'https://api.german-ocr.de');

            $client = new GermanOcrClient(
                httpClient: $httpClient,
                apiKey: 'gocr_test-key',
                apiSecret: 'test-secret',
                baseUrl: 'https://api.german-ocr.de',
                defaultModel: 'german-ocr',
                defaultOutputFormat: 'json',
                pollingInterval: 10,
                pollingTimeout: 500,
            );

            $client->analyze($tmpFile, 'german-ocr-ultra');

            $this->assertStringContainsString('/v1/analyze', $requestedUrl);
        } finally {
            @unlink($tmpFile);
        }
    }

    // ---------------------------------------------------------------
    // getJob()
    // ---------------------------------------------------------------

    public function testGetJobReturnsCompletedJob(): void
    {
        $client = $this->createClient([
            new MockResponse(json_encode([
                'job_id' => 'job-456',
                'status' => 'completed',
                'result' => [
                    'text' => 'Hello World',
                    'model_used' => 'german-ocr-ultra',
                    'processing_time_ms' => 800,
                    'pages' => [['page' => 1, 'text' => 'Hello World']],
                    'fields' => ['invoice_number' => 'INV-001'],
                    'confidence' => 0.95,
                ],
            ]), ['http_code' => 200]),
        ]);

        $job = $client->getJob('job-456');

        $this->assertTrue($job->isCompleted());
        $this->assertNotNull($job->getResult());
        $this->assertSame('Hello World', $job->getResult()->getText());
        $this->assertSame('german-ocr-ultra', $job->getResult()->getModelUsed());
        $this->assertSame(800, $job->getResult()->getProcessingTimeMs());
        $this->assertSame(0.95, $job->getResult()->getConfidence());
        $this->assertSame('INV-001', $job->getResult()->getField('invoice_number'));
    }

    public function testGetJobHandlesFailedJob(): void
    {
        $client = $this->createClient([
            new MockResponse(json_encode([
                'job_id' => 'job-789',
                'status' => 'failed',
                'error' => 'Unsupported file format',
            ]), ['http_code' => 200]),
        ]);

        $job = $client->getJob('job-789');

        $this->assertTrue($job->isFailed());
        $this->assertSame('Unsupported file format', $job->getError());
    }

    public function testGetJobReturnsProgress(): void
    {
        $client = $this->createClient([
            new MockResponse(json_encode([
                'job_id' => 'job-progress',
                'status' => 'processing',
                'progress' => 45,
            ]), ['http_code' => 200]),
        ]);

        $job = $client->getJob('job-progress');

        $this->assertTrue($job->isPending());
        $this->assertSame(45, $job->getProgress());
    }

    // ---------------------------------------------------------------
    // cancelJob()
    // ---------------------------------------------------------------

    public function testCancelJob(): void
    {
        $client = $this->createClient([
            new MockResponse(json_encode([
                'status' => 'cancelled',
            ]), ['http_code' => 200]),
        ]);

        $result = $client->cancelJob('job-cancel-1');

        $this->assertSame('cancelled', $result['status']);
    }

    // ---------------------------------------------------------------
    // balance() and usage()
    // ---------------------------------------------------------------

    public function testBalance(): void
    {
        $client = $this->createClient([
            new MockResponse(json_encode([
                'balance' => 42.50,
                'currency' => 'EUR',
            ]), ['http_code' => 200]),
        ]);

        $data = $client->balance();

        $this->assertSame(42.50, $data['balance']);
        $this->assertSame('EUR', $data['currency']);
    }

    public function testUsage(): void
    {
        $client = $this->createClient([
            new MockResponse(json_encode([
                'total_requests' => 150,
                'total_pages' => 320,
            ]), ['http_code' => 200]),
        ]);

        $data = $client->usage();

        $this->assertSame(150, $data['total_requests']);
        $this->assertSame(320, $data['total_pages']);
    }

    // ---------------------------------------------------------------
    // Error handling
    // ---------------------------------------------------------------

    public function testAuthenticationException(): void
    {
        $client = $this->createClient([
            new MockResponse(json_encode([
                'error' => 'Invalid credentials',
            ]), ['http_code' => 401]),
        ]);

        $this->expectException(AuthenticationException::class);

        $client->getJob('job-123');
    }

    public function testQuotaExceededException(): void
    {
        $client = $this->createClient([
            new MockResponse(json_encode([
                'error' => 'Rate limit exceeded',
                'reset_at' => '2026-01-01T00:00:00Z',
            ]), ['http_code' => 429]),
        ]);

        $this->expectException(QuotaExceededException::class);

        $client->getJob('job-123');
    }

    public function testServerErrorThrowsGermanOcrException(): void
    {
        $client = $this->createClient([
            new MockResponse(json_encode([
                'error' => 'Internal server error',
            ]), ['http_code' => 500]),
        ]);

        $this->expectException(GermanOcrException::class);
        $this->expectExceptionMessage('Internal server error');

        $client->getJob('job-123');
    }

    // ---------------------------------------------------------------
    // Polling
    // ---------------------------------------------------------------

    public function testWaitForJobPollsUntilComplete(): void
    {
        $client = $this->createClient([
            new MockResponse(json_encode([
                'job_id' => 'job-poll',
                'status' => 'processing',
                'progress' => 30,
            ]), ['http_code' => 200]),
            new MockResponse(json_encode([
                'job_id' => 'job-poll',
                'status' => 'processing',
                'progress' => 70,
            ]), ['http_code' => 200]),
            new MockResponse(json_encode([
                'job_id' => 'job-poll',
                'status' => 'completed',
                'result' => [
                    'text' => 'Done',
                    'model_used' => 'german-ocr',
                    'processing_time_ms' => 3000,
                ],
            ]), ['http_code' => 200]),
        ]);

        $job = $client->waitForJob('job-poll');

        $this->assertTrue($job->isCompleted());
        $this->assertSame('Done', $job->getResult()->getText());
        $this->assertSame(3000, $job->getResult()->getProcessingTimeMs());
    }

    public function testWaitForJobTimesOut(): void
    {
        $httpClient = new MockHttpClient(function () {
            return new MockResponse(json_encode([
                'job_id' => 'job-timeout',
                'status' => 'processing',
            ]), ['http_code' => 200]);
        }, 'https://api.german-ocr.de');

        $client = new GermanOcrClient(
            httpClient: $httpClient,
            apiKey: 'gocr_test-key',
            apiSecret: 'test-secret',
            baseUrl: 'https://api.german-ocr.de',
            defaultModel: 'german-ocr',
            defaultOutputFormat: 'json',
            pollingInterval: 10,
            pollingTimeout: 50,
        );

        $this->expectException(GermanOcrException::class);
        $this->expectExceptionMessage('Polling timeout');

        $client->waitForJob('job-timeout');
    }

    // ---------------------------------------------------------------
    // analyzeAndWait — returns immediately on synchronous 200
    // ---------------------------------------------------------------

    public function testAnalyzeAndWaitReturnImmediatelyOn200(): void
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'ocr_test_');
        file_put_contents($tmpFile, 'invoice content');

        try {
            $client = $this->createClient([
                new MockResponse(json_encode([
                    'text' => 'Invoice #123',
                    'model_used' => 'german-ocr-ultra',
                    'processing_time_ms' => 900,
                ]), ['http_code' => 200]),
            ]);

            $job = $client->analyzeAndWait($tmpFile, 'german-ocr-ultra');

            $this->assertTrue($job->isCompleted());
            $this->assertSame('Invoice #123', $job->getResult()->getText());
        } finally {
            @unlink($tmpFile);
        }
    }

    public function testAnalyzeAndWaitPollsOn202(): void
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'ocr_test_');
        file_put_contents($tmpFile, 'invoice content');

        try {
            $client = $this->createClient([
                // analyze response — 202 async
                new MockResponse(json_encode([
                    'job_id' => 'job-wait',
                    'status' => 'pending',
                ]), ['http_code' => 202]),
                // first poll — completed
                new MockResponse(json_encode([
                    'job_id' => 'job-wait',
                    'status' => 'completed',
                    'result' => [
                        'text' => 'Invoice #456',
                        'model_used' => 'german-ocr',
                        'processing_time_ms' => 1500,
                        'fields' => ['total' => '1500.00'],
                    ],
                ]), ['http_code' => 200]),
            ]);

            $job = $client->analyzeAndWait($tmpFile);

            $this->assertTrue($job->isCompleted());
            $this->assertSame('1500.00', $job->getResult()->getField('total'));
        } finally {
            @unlink($tmpFile);
        }
    }
}
