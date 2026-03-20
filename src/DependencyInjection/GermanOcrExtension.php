<?php

declare(strict_types=1);

namespace GermanOcr\SymfonyBundle\DependencyInjection;

use GermanOcr\SymfonyBundle\Client\GermanOcrClient;
use GermanOcr\SymfonyBundle\Message\ProcessDocumentHandler;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;

class GermanOcrExtension extends Extension
{
    public function load(array $configs, ContainerBuilder $container): void
    {
        $configuration = new Configuration();
        $config = $this->processConfiguration($configuration, $configs);

        $container->setParameter('german_ocr.api_key', $config['api_key']);
        $container->setParameter('german_ocr.api_secret', $config['api_secret']);
        $container->setParameter('german_ocr.base_url', $config['base_url']);
        $container->setParameter('german_ocr.default_model', $config['default_model']);
        $container->setParameter('german_ocr.default_output_format', $config['default_output_format']);
        $container->setParameter('german_ocr.polling.interval', $config['polling']['interval']);
        $container->setParameter('german_ocr.polling.timeout', $config['polling']['timeout']);

        $loader = new YamlFileLoader($container, new FileLocator(\dirname(__DIR__, 2) . '/config'));
        $loader->load('services.yaml');
    }

    public function getAlias(): string
    {
        return 'german_ocr';
    }
}
