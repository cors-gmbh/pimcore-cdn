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

namespace CORS\Bundle\CdnBundle\Tests\Behat\Context\Hook;

use Behat\Behat\Context\Context;
use Behat\Hook\AfterScenario;
use Behat\Hook\BeforeScenario;
use CORS\Bundle\CdnBundle\Tests\Behat\Http\CdnHttpFake;
use CORS\Bundle\CdnBundle\Tests\Behat\Service\PurgeQueueWorker;
use CORS\Bundle\CdnBundle\Tests\Behat\Service\ScenarioEnvironment;
use CORS\Bundle\CdnBundle\Tests\Behat\Service\ScenarioFiles;
use Doctrine\DBAL\Connection;
use Google\Auth\HttpHandler\HttpClientCache;
use Pimcore\Model\Asset\Image\Thumbnail\Config as ImageThumbnailConfig;
use Pimcore\Model\Asset\Video\Thumbnail\Config as VideoThumbnailConfig;

/**
 * Isolation of the scenarios. FriendsOfBehat boots the kernel anew for every scenario, which gives every scenario a
 * fresh container, so the fake network, the scenario configuration and the purge clients (the token cache of the Azure
 * client too) start empty. What outlives the container is reset here: the purge queues, the environment variables,
 * the HTTP client Google's auth library keeps in a static, and the files and thumbnail configurations of a scenario.
 *
 * This context comes before the kit's hooks: Pimcore creates its CDN purge listener with CDN_PROVIDER of the moment
 * the first asset event is dispatched, and the kit deletes the assets of the last scenario with Asset::delete(). The
 * assets are therefore deleted after every scenario here, while its container still exists, and leftovers of an
 * aborted run are removed without events.
 */
final class CdnContext implements Context
{
    public function __construct(
        private Connection $connection,
        private CdnHttpFake $http,
        private ScenarioEnvironment $environment,
        private PurgeQueueWorker $worker,
        private ScenarioFiles $files,
    ) {
    }

    #[BeforeScenario]
    public function removeLeftoversWithoutEvents(): void
    {
        // Thumbnail configurations of the scenarios are stored in the settings store (config/packages/test/cors_cdn.yaml)
        $this->connection->executeStatement("DELETE FROM settings_store WHERE scope IN ('pimcore_image_thumbnails', 'pimcore_video_thumbnails')");

        if (false === $this->connection->fetchOne('SELECT id FROM assets WHERE id <> 1 LIMIT 1')) {
            return;
        }

        $this->connection->executeStatement('DELETE FROM assets_metadata WHERE cid <> 1');
        $this->connection->executeStatement('DELETE FROM assets_image_thumbnail_cache WHERE cid <> 1');
        $this->connection->executeStatement('DELETE FROM assets WHERE id <> 1');
    }

    #[BeforeScenario]
    public function purgeQueues(): void
    {
        $this->worker->purge();
    }

    #[BeforeScenario]
    public function fakeTheNetwork(): void
    {
        // Google's auth library sends its token requests through this client (ApplicationDefaultCredentials and the
        // credentials it creates take it from HttpClientCache when they are given no HTTP handler, as in the bundle).
        HttpClientCache::setHttpClient($this->http->client());

        // No credentials of the machine reach a scenario: the SDKs only see what the scenario sets.
        $this->environment->set('GOOGLE_APPLICATION_CREDENTIALS', $this->files->path('no-google-credentials.json'));
        $this->environment->set('AWS_ACCESS_KEY_ID', null);
        $this->environment->set('AWS_SECRET_ACCESS_KEY', null);
        $this->environment->set('AWS_SESSION_TOKEN', null);
        $this->environment->set('AWS_PROFILE', null);
        $this->environment->set('AWS_SHARED_CREDENTIALS_FILE', $this->files->path('no-aws-credentials'));
        $this->environment->set('AWS_CONFIG_FILE', $this->files->path('no-aws-config'));
        $this->environment->set('AWS_EC2_METADATA_DISABLED', 'true');
        $this->environment->set('AWS_CONTAINER_CREDENTIALS_RELATIVE_URI', null);
        $this->environment->set('AWS_CONTAINER_CREDENTIALS_FULL_URI', null);
        $this->environment->set('AWS_WEB_IDENTITY_TOKEN_FILE', null);
    }

    #[AfterScenario]
    public function deleteTheElementsOfTheScenario(): void
    {
        foreach ($this->files->thumbnailConfigurations() as [$type, $name]) {
            $config = 'video' === $type ? VideoThumbnailConfig::getByName($name) : ImageThumbnailConfig::getByName($name);
            $config?->delete();
        }

        $list = new \Pimcore\Model\Asset\Listing();
        $list->setCondition('id <> 1 AND parentId = 1');
        foreach ($list->getAssets() as $asset) {
            $asset->delete();
        }
    }

    #[AfterScenario]
    public function restoreTheProcess(): void
    {
        ScenarioEnvironment::restore();
        HttpClientCache::setHttpClient(null);
        $this->files->remove();
    }
}
