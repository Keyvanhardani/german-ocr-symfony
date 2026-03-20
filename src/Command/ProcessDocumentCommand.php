<?php

declare(strict_types=1);

namespace GermanOcr\SymfonyBundle\Command;

use GermanOcr\SymfonyBundle\Client\GermanOcrClient;
use GermanOcr\SymfonyBundle\DependencyInjection\Configuration;
use GermanOcr\SymfonyBundle\Exception\GermanOcrException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'german-ocr:process',
    description: 'Process a document through the German-OCR API',
)]
class ProcessDocumentCommand extends Command
{
    public function __construct(
        private readonly GermanOcrClient $client,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('file', InputArgument::OPTIONAL, 'Path to the document file')
            ->addOption('model', 'm', InputOption::VALUE_REQUIRED, 'OCR model to use', null)
            ->addOption('prompt', 'p', InputOption::VALUE_REQUIRED, 'Prompt / instruction for the model', null)
            ->addOption('format', 'f', InputOption::VALUE_REQUIRED, 'Output format: json, markdown, text, n8n', null)
            ->addOption('async', null, InputOption::VALUE_NONE, 'Submit the job without waiting for results')
            ->addOption('job-id', 'j', InputOption::VALUE_REQUIRED, 'Check status of an existing job instead of submitting a new one')
            ->addOption('cancel', null, InputOption::VALUE_REQUIRED, 'Cancel a pending/processing job by ID')
            ->addOption('balance', null, InputOption::VALUE_NONE, 'Show account balance')
            ->addOption('usage', null, InputOption::VALUE_NONE, 'Show API usage statistics')
            ->addOption('output', 'o', InputOption::VALUE_REQUIRED, 'Write extracted text to a file')
            ->setHelp(<<<'HELP'
The <info>german-ocr:process</info> command submits a document to the German-OCR API for processing.

  <info>bin/console german-ocr:process /path/to/document.pdf</info>

Use a specific model:
  <info>bin/console german-ocr:process invoice.pdf --model=german-ocr-max</info>

With a prompt:
  <info>bin/console german-ocr:process invoice.pdf --prompt="Extract invoice number and total"</info>

Specify output format:
  <info>bin/console german-ocr:process invoice.pdf --format=markdown</info>

Async mode (submit and get job ID):
  <info>bin/console german-ocr:process invoice.pdf --async</info>

Check an existing job:
  <info>bin/console german-ocr:process --job-id=abc-123</info>

Cancel a job:
  <info>bin/console german-ocr:process --cancel=abc-123</info>

Check balance / usage:
  <info>bin/console german-ocr:process --balance</info>
  <info>bin/console german-ocr:process --usage</info>

Available models: german-ocr, german-ocr-pro, german-ocr-ultra, german-ocr-max (v2), privacy-shield
Output formats: json, markdown, text, n8n
HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        // Balance check
        if ($input->getOption('balance')) {
            return $this->showBalance($io);
        }

        // Usage check
        if ($input->getOption('usage')) {
            return $this->showUsage($io);
        }

        // Cancel a job
        $cancelId = $input->getOption('cancel');
        if ($cancelId !== null) {
            return $this->cancelJob($io, $cancelId);
        }

        // Check existing job
        $jobId = $input->getOption('job-id');
        if ($jobId !== null) {
            return $this->checkJob($io, $jobId);
        }

        $filePath = $input->getArgument('file');
        if (!\is_string($filePath) || $filePath === '') {
            $io->error('File argument is required (unless using --job-id, --cancel, --balance, or --usage).');
            return Command::FAILURE;
        }

        $realPath = realpath($filePath);
        if ($realPath === false || !is_file($realPath)) {
            $io->error(sprintf('File not found: %s', $filePath));
            return Command::FAILURE;
        }

        $model = $input->getOption('model');
        if ($model !== null && !\in_array($model, Configuration::VALID_MODELS, true)) {
            $io->error(sprintf(
                'Invalid model "%s". Available: %s',
                $model,
                implode(', ', Configuration::VALID_MODELS),
            ));
            return Command::FAILURE;
        }

        $prompt = $input->getOption('prompt');
        $outputFormat = $input->getOption('format');

        if ($outputFormat !== null && !\in_array($outputFormat, Configuration::VALID_OUTPUT_FORMATS, true)) {
            $io->error(sprintf(
                'Invalid output format "%s". Available: %s',
                $outputFormat,
                implode(', ', Configuration::VALID_OUTPUT_FORMATS),
            ));
            return Command::FAILURE;
        }

        $async = $input->getOption('async');

        $io->title('German-OCR Document Processing');
        $io->text(sprintf('File: <info>%s</info>', $realPath));
        $io->text(sprintf('Model: <info>%s</info>', $model ?? 'default'));
        if ($outputFormat !== null) {
            $io->text(sprintf('Output format: <info>%s</info>', $outputFormat));
        }

        try {
            if ($async) {
                return $this->submitAsync($io, $realPath, $model, $prompt, $outputFormat);
            }

            return $this->submitAndWait($io, $input, $realPath, $model, $prompt, $outputFormat);
        } catch (GermanOcrException $e) {
            $io->error($e->getMessage());
            return Command::FAILURE;
        }
    }

    private function submitAsync(SymfonyStyle $io, string $filePath, ?string $model, ?string $prompt, ?string $outputFormat): int
    {
        $io->text('Submitting document...');
        $job = $this->client->analyze($filePath, $model, $prompt, $outputFormat);

        if ($job->isCompleted()) {
            $io->success('Document processed immediately (synchronous response).');
            $this->displayResult($io, $job);
            return Command::SUCCESS;
        }

        $io->success(sprintf('Job submitted: %s', $job->getJobId()));
        $io->text(sprintf('Status: %s', $job->getStatus()));
        $io->text(sprintf('Check status with: <info>bin/console german-ocr:process --job-id=%s</info>', $job->getJobId()));

        return Command::SUCCESS;
    }

    private function submitAndWait(SymfonyStyle $io, InputInterface $input, string $filePath, ?string $model, ?string $prompt, ?string $outputFormat): int
    {
        $io->text('Submitting and waiting for results...');
        $io->newLine();

        $job = $this->client->analyzeAndWait($filePath, $model, $prompt, $outputFormat);

        if ($job->isFailed()) {
            $io->error(sprintf('Job failed: %s', $job->getError() ?? 'Unknown error'));
            return Command::FAILURE;
        }

        $result = $job->getResult();
        if ($result === null) {
            $io->warning('Job completed but no result was returned.');
            return Command::SUCCESS;
        }

        $jobId = $job->getJobId();
        $io->success(sprintf('Job %s completed successfully.', $jobId !== '' ? $jobId : '(immediate)'));

        if ($result->getModelUsed() !== null) {
            $io->text(sprintf('Model used: <info>%s</info>', $result->getModelUsed()));
        }

        if ($result->getProcessingTimeMs() !== null) {
            $io->text(sprintf('Processing time: <info>%d ms</info>', $result->getProcessingTimeMs()));
        }

        if ($result->getConfidence() !== null) {
            $io->text(sprintf('Confidence: <info>%.1f%%</info>', $result->getConfidence() * 100));
        }

        $pageCount = \count($result->getPages());
        if ($pageCount > 0) {
            $io->text(sprintf('Pages: <info>%d</info>', $pageCount));
        }

        $fields = $result->getFields();
        if (!empty($fields)) {
            $io->section('Extracted Fields');
            $rows = [];
            foreach ($fields as $key => $value) {
                $rows[] = [$key, \is_array($value) ? json_encode($value, \JSON_UNESCAPED_UNICODE) : (string) $value];
            }
            $io->table(['Field', 'Value'], $rows);
        }

        $text = $result->getText();
        if ($text !== '') {
            $outputFile = $input->getOption('output');
            if ($outputFile !== null) {
                file_put_contents($outputFile, $text);
                $io->text(sprintf('Text written to: <info>%s</info>', $outputFile));
            } else {
                $io->section('Extracted Text');
                $io->text($text);
            }
        }

        return Command::SUCCESS;
    }

    private function checkJob(SymfonyStyle $io, string $jobId): int
    {
        $io->title('German-OCR Job Status');

        try {
            $job = $this->client->getJob($jobId);
        } catch (GermanOcrException $e) {
            $io->error($e->getMessage());
            return Command::FAILURE;
        }

        $io->text(sprintf('Job ID: <info>%s</info>', $job->getJobId()));
        $io->text(sprintf('Status: <info>%s</info>', $job->getStatus()));

        if ($job->getProgress() !== null) {
            $io->text(sprintf('Progress: <info>%d%%</info>', $job->getProgress()));
        }

        if ($job->isCompleted()) {
            $this->displayResult($io, $job);
        } elseif ($job->isFailed()) {
            $io->error(sprintf('Job failed: %s', $job->getError() ?? 'Unknown error'));
            return Command::FAILURE;
        } else {
            $io->note('Job is still processing. Check back later.');
        }

        return Command::SUCCESS;
    }

    private function cancelJob(SymfonyStyle $io, string $jobId): int
    {
        $io->title('German-OCR Cancel Job');

        try {
            $result = $this->client->cancelJob($jobId);
            $io->success(sprintf('Job %s cancelled.', $jobId));
            if (isset($result['status'])) {
                $io->text(sprintf('Status: %s', $result['status']));
            }
        } catch (GermanOcrException $e) {
            $io->error($e->getMessage());
            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    private function showBalance(SymfonyStyle $io): int
    {
        $io->title('German-OCR Account Balance');

        try {
            $data = $this->client->balance();
            foreach ($data as $key => $value) {
                $io->text(sprintf('<info>%s</info>: %s', $key, \is_array($value) ? json_encode($value) : (string) $value));
            }
        } catch (GermanOcrException $e) {
            $io->error($e->getMessage());
            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    private function showUsage(SymfonyStyle $io): int
    {
        $io->title('German-OCR API Usage');

        try {
            $data = $this->client->usage();
            foreach ($data as $key => $value) {
                $io->text(sprintf('<info>%s</info>: %s', $key, \is_array($value) ? json_encode($value) : (string) $value));
            }
        } catch (GermanOcrException $e) {
            $io->error($e->getMessage());
            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    private function displayResult(SymfonyStyle $io, \GermanOcr\SymfonyBundle\Model\OcrJob $job): void
    {
        $result = $job->getResult();
        if ($result === null) {
            $io->warning('Job completed but no result was returned.');
            return;
        }

        $io->success('Job completed.');

        if ($result->getModelUsed() !== null) {
            $io->text(sprintf('Model used: %s', $result->getModelUsed()));
        }
        if ($result->getProcessingTimeMs() !== null) {
            $io->text(sprintf('Processing time: %d ms', $result->getProcessingTimeMs()));
        }
        if ($result->getConfidence() !== null) {
            $io->text(sprintf('Confidence: %.1f%%', $result->getConfidence() * 100));
        }

        $io->section('Text');
        $io->text($result->getText());
    }
}
