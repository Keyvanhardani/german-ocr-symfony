<?php

declare(strict_types=1);

namespace GermanOcr\SymfonyBundle\Tests\DependencyInjection;

use GermanOcr\SymfonyBundle\Client\GermanOcrClient;
use GermanOcr\SymfonyBundle\DependencyInjection\Configuration;
use GermanOcr\SymfonyBundle\DependencyInjection\GermanOcrExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;

class GermanOcrExtensionTest extends TestCase
{
    public function testDefaultConfiguration(): void
    {
        $processor = new Processor();
        $configuration = new Configuration();

        $config = $processor->processConfiguration($configuration, [
            'german_ocr' => [
                'api_key' => 'gocr_my-key',
                'api_secret' => 'my-secret',
            ],
        ]);

        $this->assertSame('gocr_my-key', $config['api_key']);
        $this->assertSame('my-secret', $config['api_secret']);
        $this->assertSame('https://api.german-ocr.de', $config['base_url']);
        $this->assertSame('german-ocr', $config['default_model']);
        $this->assertSame('json', $config['default_output_format']);
        $this->assertSame(1000, $config['polling']['interval']);
        $this->assertSame(120000, $config['polling']['timeout']);
    }

    public function testFullConfiguration(): void
    {
        $processor = new Processor();
        $configuration = new Configuration();

        $config = $processor->processConfiguration($configuration, [
            'german_ocr' => [
                'api_key' => 'gocr_custom-key',
                'api_secret' => 'custom-secret',
                'base_url' => 'https://custom.api.de',
                'default_model' => 'german-ocr-max',
                'default_output_format' => 'markdown',
                'polling' => [
                    'interval' => 2000,
                    'timeout' => 60000,
                ],
            ],
        ]);

        $this->assertSame('gocr_custom-key', $config['api_key']);
        $this->assertSame('custom-secret', $config['api_secret']);
        $this->assertSame('https://custom.api.de', $config['base_url']);
        $this->assertSame('german-ocr-max', $config['default_model']);
        $this->assertSame('markdown', $config['default_output_format']);
        $this->assertSame(2000, $config['polling']['interval']);
        $this->assertSame(60000, $config['polling']['timeout']);
    }

    public function testInvalidModelThrowsException(): void
    {
        $processor = new Processor();
        $configuration = new Configuration();

        $this->expectException(InvalidConfigurationException::class);

        $processor->processConfiguration($configuration, [
            'german_ocr' => [
                'api_key' => 'gocr_key',
                'api_secret' => 'secret',
                'default_model' => 'invalid-model',
            ],
        ]);
    }

    public function testInvalidOutputFormatThrowsException(): void
    {
        $processor = new Processor();
        $configuration = new Configuration();

        $this->expectException(InvalidConfigurationException::class);

        $processor->processConfiguration($configuration, [
            'german_ocr' => [
                'api_key' => 'gocr_key',
                'api_secret' => 'secret',
                'default_output_format' => 'xml',
            ],
        ]);
    }

    public function testMissingApiKeyThrowsException(): void
    {
        $processor = new Processor();
        $configuration = new Configuration();

        $this->expectException(InvalidConfigurationException::class);

        $processor->processConfiguration($configuration, [
            'german_ocr' => [
                'api_secret' => 'secret',
            ],
        ]);
    }

    public function testMissingApiSecretThrowsException(): void
    {
        $processor = new Processor();
        $configuration = new Configuration();

        $this->expectException(InvalidConfigurationException::class);

        $processor->processConfiguration($configuration, [
            'german_ocr' => [
                'api_key' => 'gocr_key',
            ],
        ]);
    }

    public function testExtensionLoadsServices(): void
    {
        $container = new ContainerBuilder();
        $container->register('http_client', \stdClass::class);
        $container->register('event_dispatcher', \stdClass::class);

        $extension = new GermanOcrExtension();
        $extension->load([
            'german_ocr' => [
                'api_key' => 'gocr_test-key',
                'api_secret' => 'test-secret',
            ],
        ], $container);

        $this->assertTrue($container->hasDefinition('german_ocr.client'));
        $this->assertTrue($container->hasAlias(GermanOcrClient::class));
        $this->assertTrue($container->hasDefinition('german_ocr.command.process_document'));
        $this->assertTrue($container->hasDefinition('german_ocr.message_handler.process_document'));

        $this->assertSame('gocr_test-key', $container->getParameter('german_ocr.api_key'));
        $this->assertSame('test-secret', $container->getParameter('german_ocr.api_secret'));
        $this->assertSame('german-ocr', $container->getParameter('german_ocr.default_model'));
        $this->assertSame('json', $container->getParameter('german_ocr.default_output_format'));
    }

    public function testAllValidModelsAccepted(): void
    {
        $processor = new Processor();
        $configuration = new Configuration();

        foreach (Configuration::VALID_MODELS as $model) {
            $config = $processor->processConfiguration($configuration, [
                'german_ocr' => [
                    'api_key' => 'gocr_key',
                    'api_secret' => 'secret',
                    'default_model' => $model,
                ],
            ]);

            $this->assertSame($model, $config['default_model']);
        }
    }

    public function testAllValidOutputFormatsAccepted(): void
    {
        $processor = new Processor();
        $configuration = new Configuration();

        foreach (Configuration::VALID_OUTPUT_FORMATS as $format) {
            $config = $processor->processConfiguration($configuration, [
                'german_ocr' => [
                    'api_key' => 'gocr_key',
                    'api_secret' => 'secret',
                    'default_output_format' => $format,
                ],
            ]);

            $this->assertSame($format, $config['default_output_format']);
        }
    }

    public function testExtensionAlias(): void
    {
        $extension = new GermanOcrExtension();
        $this->assertSame('german_ocr', $extension->getAlias());
    }

    public function testOldTurboModelIsRejected(): void
    {
        $processor = new Processor();
        $configuration = new Configuration();

        $this->expectException(InvalidConfigurationException::class);

        $processor->processConfiguration($configuration, [
            'german_ocr' => [
                'api_key' => 'gocr_key',
                'api_secret' => 'secret',
                'default_model' => 'german-ocr-turbo',
            ],
        ]);
    }
}
