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

use Pimcore\Cdn\PurgeClientInterface;

/**
 * Test environment only: decorates Pimcore's CdnPurgeClientRegistry, the purge client of Pimcore's message handlers
 * and of pimcore:cdn:purge. Without a scenario configuration it is the registry of the app; with one, Pimcore's
 * registry in the scenario container (ScenarioCdnConfiguration), which selects the purge client by CDN_PROVIDER as
 * always.
 */
final class ScenarioPurgeClientRegistry implements PurgeClientInterface
{
    public function __construct(
        private PurgeClientInterface $inner,
        private ScenarioCdnConfiguration $configuration,
    ) {
    }

    #[\Override]
    public function purgeByTag(string $tag): void
    {
        $this->registry()->purgeByTag($tag);
    }

    #[\Override]
    public function purgeByTags(array $tags): void
    {
        $this->registry()->purgeByTags($tags);
    }

    #[\Override]
    public function purgeByUrl(string $url): void
    {
        $this->registry()->purgeByUrl($url);
    }

    private function registry(): PurgeClientInterface
    {
        if (!$this->configuration->isConfigured()) {
            return $this->inner;
        }

        return $this->configuration->purgeClient();
    }
}
