<?php

declare(strict_types=1);

/*
 * CORS GmbH
 *
 * This source file is available under the MIT license
 *
 * Full copyright and license information is available in
 * LICENSE.md which is distributed with this source code.
 *
 * @copyright  Copyright (c) CORS GmbH (https://www.cors.gmbh)
 * @license    https://opensource.org/license/mit MIT
 */

namespace CORS\Bundle\CdnBundle\Tests\Behat\Service;

use Aws\Handler\Guzzle\GuzzleHandler;
use CORS\Bundle\CdnBundle\DependencyInjection\CORSCdnExtension;
use CORS\Bundle\CdnBundle\EventListener\CacheTagHeaderRewriteListener;
use CORS\Bundle\CdnBundle\Tests\Behat\DependencyInjection\FakeCdnHttpPass;
use CORS\Bundle\CdnBundle\Tests\Behat\DependencyInjection\PublicServicePass;
use CORS\Bundle\CdnBundle\Tests\Behat\Http\CdnHttpFake;
use GuzzleHttp\ClientInterface;
use Pimcore\Cdn\AssetWebPath;
use Pimcore\Cdn\CdnPurgeClientRegistry;
use Pimcore\Cdn\FastlyPurgeClient;
use Pimcore\Cdn\NullPurgeClient;
use Pimcore\Cdn\PurgeClientInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Yaml\Yaml;
use Webmozart\Assert\Assert;

/**
 * The `cors_cdn` configuration of a scenario. The test app has one configuration (the bundle's defaults, credentials
 * from environment variables); a scenario that needs another one ("Given the bundle is configured with:") gets a
 * container of its own for the bundle, built from that configuration by the bundle's own code: its extension (the
 * Configuration tree and its validation, services.yaml, the SDK-dependent Google and AWS clients), autowiring with the
 * bundle's #[Autowire] attributes and the `pimcore.cdn.purge_client` tags of #[AutoconfigureTag]. Only the source of
 * the configuration differs from the container of the app.
 *
 * What the bundle needs from Pimcore comes from the app: its logger, AssetWebPath, the CDN base URL parameter, and
 * Pimcore's own purge clients (`null`, `fastly`) registered as Pimcore registers them. The network is the app's
 * CdnHttpFake. Pimcore's purge client registry and the bundle's Cache-Tag listener of the app hand over to this
 * container while a scenario configuration exists (ScenarioPurgeClientRegistry, ScenarioCacheTagHeaderRewriteListener).
 */
final class ScenarioCdnConfiguration
{
    /**
     * @var list<array<string, mixed>>|null
     */
    private ?array $configs = null;

    private ?ContainerBuilder $container = null;

    public function __construct(
        private CdnHttpFake $http,
        private LoggerInterface $logger,
        private AssetWebPath $assetWebPath,
        private ContainerInterface $appParameters,
    ) {
    }

    /**
     * @param string $yaml the configuration file, with or without the `cors_cdn:` key
     */
    public function configure(string $yaml): void
    {
        $parsed = Yaml::parse($yaml);
        if (!is_array($parsed)) {
            $parsed = [];
        }

        /** @var array<string, mixed> $config */
        $config = array_key_exists('cors_cdn', $parsed) ? ($parsed['cors_cdn'] ?? []) : $parsed;
        $this->configs[] = $config;
        $this->container = null;
    }

    public function isConfigured(): bool
    {
        return null !== $this->configs;
    }

    /**
     * Compiles the container of the configuration; the exception of an invalid configuration is the bundle's.
     */
    public function container(): ContainerBuilder
    {
        if (null === $this->configs) {
            throw new \LogicException('The scenario has no configuration of its own.');
        }

        return $this->container ??= $this->build($this->configs);
    }

    /**
     * Runs the bundle's extension on the configuration only, without compiling (the parameters it sets, the
     * services it defines).
     *
     * @param list<array<string, mixed>> $configs
     */
    public static function load(array $configs): ContainerBuilder
    {
        $container = new ContainerBuilder();
        (new CORSCdnExtension())->load($configs, $container);

        return $container;
    }

    public function purgeClient(): PurgeClientInterface
    {
        /** @var PurgeClientInterface $registry */
        $registry = $this->container()->get(CdnPurgeClientRegistry::class);

        return $registry;
    }

    public function cacheTagHeaderRewriteListener(): CacheTagHeaderRewriteListener
    {
        /** @var CacheTagHeaderRewriteListener $listener */
        $listener = $this->container()->get(CacheTagHeaderRewriteListener::class);

        return $listener;
    }

    /**
     * @param list<array<string, mixed>> $configs
     */
    private function build(array $configs): ContainerBuilder
    {
        $container = new ContainerBuilder();

        $extension = new CORSCdnExtension();
        $container->registerExtension($extension);
        foreach ($configs as $config) {
            $container->loadFromExtension($extension->getAlias(), $config);
        }

        // What the bundle takes from Pimcore
        foreach (['pimcore.cdn.base_url', 'pimcore.cdn.fastly.api_token', 'pimcore.cdn.fastly.service_id', 'pimcore.cdn.fastly.api_base_url'] as $parameter) {
            $container->setParameter($parameter, $this->appParameter($parameter));
        }

        foreach ([LoggerInterface::class, AssetWebPath::class, FakeCdnHttpPass::HTTP_CLIENT, FakeCdnHttpPass::AWS_HTTP_HANDLER] as $id) {
            $container->register($id)->setSynthetic(true);
        }
        $container->setAlias(ClientInterface::class, FakeCdnHttpPass::HTTP_CLIENT);

        // Pimcore's own purge clients, as config/cdn.yaml of Pimcore's core bundle registers them
        foreach ([NullPurgeClient::class, FastlyPurgeClient::class] as $class) {
            $container->register($class)->setAutowired(true)->setAutoconfigured(true);
        }

        // Pimcore's registry, which selects the purge client by CDN_PROVIDER from the services tagged
        // `pimcore.cdn.purge_client`
        $container->register(CdnPurgeClientRegistry::class)->setAutowired(true)->setPublic(true);

        $container->addCompilerPass(new FakeCdnHttpPass());
        // Not referenced by any other service of this container: public, so that compiling does not remove it
        $container->addCompilerPass(new PublicServicePass(CacheTagHeaderRewriteListener::class), PassConfig::TYPE_BEFORE_OPTIMIZATION, -10);

        // The environment variables of the scenario are set by now: resolve them like the app container does when it
        // creates the services.
        $container->compile(true);

        $container->set(LoggerInterface::class, $this->logger);
        $container->set(AssetWebPath::class, $this->assetWebPath);
        $container->set(FakeCdnHttpPass::HTTP_CLIENT, $this->http->client());
        $container->set(FakeCdnHttpPass::AWS_HTTP_HANDLER, new GuzzleHandler($this->http->client()));

        return $container;
    }

    private function appParameter(string $name): ?string
    {
        $value = $this->appParameters->getParameter($name);
        Assert::nullOrString($value, sprintf('The app parameter %s is expected to be a string.', $name));

        return $value;
    }
}
