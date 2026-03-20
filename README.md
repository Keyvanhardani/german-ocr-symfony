# German-OCR Symfony Bundle

Symfony bundle for the [German-OCR API](https://api.german-ocr.de) -- document analysis, OCR, and privacy features.

## Requirements

- PHP 8.1+
- Symfony 6.4 or 7.x
- `symfony/http-client`
- `symfony/messenger` (for async processing)

## Installation

```bash
composer require german-ocr/symfony-bundle
```

## Configuration

Create `config/packages/german_ocr.yaml`:

```yaml
german_ocr:
    api_key: '%env(GERMAN_OCR_API_KEY)%'
    api_secret: '%env(GERMAN_OCR_API_SECRET)%'
    default_model: german-ocr          # optional (default: german-ocr)
    default_output_format: json        # optional: json, markdown, text, n8n
    polling:
        interval: 1000                 # ms between status checks (default: 1000)
        timeout: 120000                # max wait time in ms (default: 120000)
```

Add your credentials to `.env.local`:

```
GERMAN_OCR_API_KEY=gocr_your-api-key
GERMAN_OCR_API_SECRET=your-api-secret
```

Authentication uses the `Authorization: Bearer {api_key}:{api_secret}` header format. API keys start with `gocr_`.

## Usage

### In a Controller / Service

```php
use GermanOcr\SymfonyBundle\Client\GermanOcrClient;

class InvoiceController extends AbstractController
{
    public function __construct(private GermanOcrClient $ocr) {}

    public function process(): Response
    {
        // Analyze a document (submits + polls until done)
        // The API may return a synchronous 200 or async 202 response.
        // analyzeAndWait() handles both transparently.
        $job = $this->ocr->analyzeAndWait('/path/to/document.pdf', 'german-ocr-ultra');
        $text = $job->getResult()->getText();
        $modelUsed = $job->getResult()->getModelUsed();
        $timeMs = $job->getResult()->getProcessingTimeMs();

        // Analyze with a custom prompt and output format
        $job = $this->ocr->analyzeAndWait(
            '/path/to/invoice.pdf',
            'german-ocr-pro',
            prompt: 'Extract invoice number, date, and total',
            outputFormat: 'json',
        );

        // Use german-ocr-max (automatically routes to v2 API)
        $job = $this->ocr->analyzeAndWait('/path/to/complex.pdf', 'german-ocr-max');

        // Extract invoice data (convenience method)
        $invoice = $this->ocr->extractInvoice('/path/to/invoice.pdf');
        $total = $invoice->getField('total');

        // Anonymize with privacy-shield
        $anonymized = $this->ocr->anonymize('/path/to/personal-data.pdf');

        // Fire-and-forget (returns immediately)
        $job = $this->ocr->analyze('/path/to/file.pdf');
        $jobId = $job->getJobId();

        // Check status later
        $status = $this->ocr->getJob($jobId);

        // Cancel a pending job
        $this->ocr->cancelJob($jobId);

        // Check account balance and usage
        $balance = $this->ocr->balance();   // GET /v1/balance
        $usage = $this->ocr->usage();       // GET /v1/usage
    }
}
```

### Async via Symfony Messenger

```php
use GermanOcr\SymfonyBundle\Message\ProcessDocumentMessage;
use Symfony\Component\Messenger\MessageBusInterface;

class UploadController extends AbstractController
{
    public function upload(MessageBusInterface $bus): Response
    {
        $bus->dispatch(new ProcessDocumentMessage(
            filePath: '/path/to/document.pdf',
            model: 'german-ocr-max',
            prompt: 'Extract all fields',
            outputFormat: 'json',
        ));

        return new Response('Processing started.');
    }
}
```

Listen for completion/failure events:

```php
use GermanOcr\SymfonyBundle\Event\OcrCompletedEvent;
use GermanOcr\SymfonyBundle\Event\OcrFailedEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener(event: OcrCompletedEvent::NAME)]
public function onOcrCompleted(OcrCompletedEvent $event): void
{
    $result = $event->getJob()->getResult();
    // Store result, notify user, etc.
}

#[AsEventListener(event: OcrFailedEvent::NAME)]
public function onOcrFailed(OcrFailedEvent $event): void
{
    $error = $event->getJob()->getError();
    // Handle failure
}
```

### Console Command

```bash
# Process a document
bin/console german-ocr:process /path/to/document.pdf

# Use a specific model
bin/console german-ocr:process invoice.pdf --model=german-ocr-ultra

# Use german-ocr-max (v2 API, highest accuracy)
bin/console german-ocr:process invoice.pdf --model=german-ocr-max

# With a prompt
bin/console german-ocr:process invoice.pdf --prompt="Extract invoice number and total"

# Specify output format
bin/console german-ocr:process invoice.pdf --format=markdown

# Async mode (get job ID immediately)
bin/console german-ocr:process invoice.pdf --async

# Check job status
bin/console german-ocr:process --job-id=abc-123

# Cancel a job
bin/console german-ocr:process --cancel=abc-123

# Check account balance
bin/console german-ocr:process --balance

# Check API usage
bin/console german-ocr:process --usage

# Save output to file
bin/console german-ocr:process document.pdf --output=result.txt
```

## API Endpoints

| Method | Endpoint | Description |
|--------|----------|-------------|
| POST | /v1/analyze | Submit document for OCR (v1 models) |
| POST | /v2/analyze | Submit document for OCR (german-ocr-max) |
| GET | /v1/jobs/{job_id} | Get job status + result + progress |
| GET | /v2/jobs/{job_id} | Get v2 job status + result |
| DELETE | /v1/jobs/{job_id} | Cancel a job |
| GET | /v1/balance | Get account balance |
| GET | /v1/usage | Get usage statistics |

The client automatically routes to `/v2/` when `german-ocr-max` is selected.

### Response Types

The API may return:
- **200** with immediate result: `{"text":"...","model_used":"...","processing_time_ms":1234}`
- **202** with async job: `{"job_id":"...","status":"pending"}` -- poll with `getJob()` or use `analyzeAndWait()`

## Available Models

| Model | API Version | Description |
|-------|-------------|-------------|
| `german-ocr` | v1 | Base model, good accuracy |
| `german-ocr-pro` | v1 | Balanced speed and accuracy |
| `german-ocr-ultra` | v1 | High accuracy |
| `german-ocr-max` | v2 | Maximum accuracy, highest cost |
| `privacy-shield` | v1 | Anonymization / PII redaction |

## Output Formats

| Format | Description |
|--------|-------------|
| `json` | Structured JSON output (default) |
| `markdown` | Markdown-formatted text |
| `text` | Plain text |
| `n8n` | n8n-compatible format |

## Error Handling

```php
use GermanOcr\SymfonyBundle\Exception\AuthenticationException;
use GermanOcr\SymfonyBundle\Exception\QuotaExceededException;
use GermanOcr\SymfonyBundle\Exception\GermanOcrException;

try {
    $result = $this->ocr->analyzeAndWait($file);
} catch (AuthenticationException $e) {
    // Invalid API key/secret (401/403)
} catch (QuotaExceededException $e) {
    // Rate limit hit (429), check $e->getResetAt()
} catch (GermanOcrException $e) {
    // Any other API error
}
```

## License

MIT
