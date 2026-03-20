<?php

declare(strict_types=1);

namespace GermanOcr\SymfonyBundle\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

class Configuration implements ConfigurationInterface
{
    public const VALID_MODELS = [
        'german-ocr',
        'german-ocr-pro',
        'german-ocr-ultra',
        'german-ocr-max',
        'privacy-shield',
    ];

    public const VALID_OUTPUT_FORMATS = [
        'json',
        'markdown',
        'text',
        'n8n',
    ];

    /** Models that require the v2 API endpoint. */
    public const V2_MODELS = [
        'german-ocr-max',
    ];

    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('german_ocr');
        $rootNode = $treeBuilder->getRootNode();

        $rootNode
            ->children()
                ->scalarNode('api_key')
                    ->isRequired()
                    ->cannotBeEmpty()
                    ->info('German-OCR API key (starts with gocr_). Use env var: %env(GERMAN_OCR_API_KEY)%')
                ->end()
                ->scalarNode('api_secret')
                    ->isRequired()
                    ->cannotBeEmpty()
                    ->info('German-OCR API secret. Use env var: %env(GERMAN_OCR_API_SECRET)%')
                ->end()
                ->scalarNode('base_url')
                    ->defaultValue('https://api.german-ocr.de')
                    ->cannotBeEmpty()
                    ->info('Base URL for the German-OCR API (without version path).')
                ->end()
                ->scalarNode('default_model')
                    ->defaultValue('german-ocr')
                    ->validate()
                        ->ifNotInArray(self::VALID_MODELS)
                        ->thenInvalid('Invalid model %s. Valid models: ' . implode(', ', self::VALID_MODELS))
                    ->end()
                    ->info('Default OCR model to use.')
                ->end()
                ->scalarNode('default_output_format')
                    ->defaultValue('json')
                    ->validate()
                        ->ifNotInArray(self::VALID_OUTPUT_FORMATS)
                        ->thenInvalid('Invalid output format %s. Valid formats: ' . implode(', ', self::VALID_OUTPUT_FORMATS))
                    ->end()
                    ->info('Default output format (json, markdown, text, n8n).')
                ->end()
                ->arrayNode('polling')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('interval')
                            ->defaultValue(1000)
                            ->min(200)
                            ->info('Polling interval in milliseconds.')
                        ->end()
                        ->integerNode('timeout')
                            ->defaultValue(120000)
                            ->min(5000)
                            ->info('Maximum polling timeout in milliseconds.')
                        ->end()
                    ->end()
                ->end()
            ->end()
        ;

        return $treeBuilder;
    }
}
