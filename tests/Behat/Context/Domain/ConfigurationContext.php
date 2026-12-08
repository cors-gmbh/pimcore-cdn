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

namespace CORS\Bundle\CdnBundle\Tests\Behat\Context\Domain;

use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\PyStringNode;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Then;
use Behat\Step\When;
use CORS\Bundle\CdnBundle\DependencyInjection\CORSCdnExtension;
use CORS\Bundle\CdnBundle\Tests\Behat\Service\ScenarioCdnConfiguration;
use CORS\Bundle\CdnBundle\Tests\Behat\Service\TablePairs;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Yaml\Yaml;
use Webmozart\Assert\Assert;

/**
 * The bundle's configuration as its extension processes it: the parameters it sets, the purge clients it registers,
 * the configurations it refuses.
 */
final class ConfigurationContext implements Context
{
    private ?ContainerBuilder $loaded = null;

    private ?\Throwable $refusal = null;

    public function __construct(
        private ScenarioCdnConfiguration $configuration,
    ) {
    }

    #[When('the bundle loads the configuration:')]
    public function theBundleLoadsTheConfiguration(PyStringNode $yaml): void
    {
        $parsed = Yaml::parse($yaml->getRaw());
        $config = is_array($parsed) ? ($parsed['cors_cdn'] ?? []) : [];
        Assert::isArray($config);

        try {
            /** @var array<string, mixed> $config */
            $this->loaded = ScenarioCdnConfiguration::load([$config]);
        } catch (\Throwable $e) {
            $this->refusal = $e;
        }
    }

    #[Then('the configuration was refused with the message :message')]
    public function theConfigurationWasRefusedWithTheMessage(string $message): void
    {
        Assert::notNull($this->refusal, 'The configuration was accepted.');
        Assert::same($this->refusal->getMessage(), $message);
    }

    #[Then('the configuration was refused with a message starting with :start')]
    public function theConfigurationWasRefusedWithAMessageStartingWith(string $start): void
    {
        Assert::notNull($this->refusal, 'The configuration was accepted.');
        Assert::startsWith($this->refusal->getMessage(), $start);
    }

    /**
     * Rows: parameter (without "cors_cdn.") and its value as YAML.
     */
    #[Then('the parameters were:')]
    public function theParametersWere(TableNode $table): void
    {
        $container = $this->loaded();

        foreach (TablePairs::of($table) as $name => $value) {
            Assert::same(
                $container->getParameter('cors_cdn.' . $name),
                Yaml::parse($value),
                sprintf('Parameter cors_cdn.%s', $name),
            );
        }
    }

    /**
     * The `provider` of every service tagged `pimcore.cdn.purge_client` once the configuration of the scenario is
     * compiled together with Pimcore's own purge clients.
     */
    #[Then('the purge clients of the providers :providers were registered')]
    public function thePurgeClientsWereRegistered(string $providers): void
    {
        $registered = [];
        foreach ($this->configuration->container()->findTaggedServiceIds(CORSCdnExtension::PURGE_CLIENT_TAG) as $tags) {
            foreach ($tags as $attributes) {
                $registered[] = $attributes['provider'] ?? null;
            }
        }
        sort($registered);

        $expected = array_map('trim', explode(',', $providers));
        sort($expected);

        Assert::same($registered, $expected);
    }

    private function loaded(): ContainerBuilder
    {
        Assert::null($this->refusal, sprintf('The configuration was refused: %s', $this->refusal?->getMessage()));

        return $this->loaded ?? throw new \LogicException('No step loaded a configuration before.');
    }
}
