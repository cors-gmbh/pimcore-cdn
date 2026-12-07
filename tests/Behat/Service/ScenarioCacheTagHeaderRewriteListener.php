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

use CORS\Bundle\CdnBundle\EventListener\CacheTagHeaderRewriteListener;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * Test environment only: decorates the bundle's CacheTagHeaderRewriteListener, on the same event and priority.
 * Without a scenario configuration it is the listener of the app; with one, the listener of the scenario container
 * (ScenarioCdnConfiguration).
 */
final class ScenarioCacheTagHeaderRewriteListener implements EventSubscriberInterface
{
    public function __construct(
        private CacheTagHeaderRewriteListener $inner,
        private ScenarioCdnConfiguration $configuration,
    ) {
    }

    #[\Override]
    public static function getSubscribedEvents(): array
    {
        return CacheTagHeaderRewriteListener::getSubscribedEvents();
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        $listener = $this->configuration->isConfigured()
            ? $this->configuration->cacheTagHeaderRewriteListener()
            : $this->inner;

        $listener->onKernelResponse($event);
    }
}
