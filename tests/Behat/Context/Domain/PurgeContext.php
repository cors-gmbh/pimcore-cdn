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
use Behat\Step\Then;
use Behat\Step\When;
use CORS\Bundle\CdnBundle\Tests\Behat\Service\PurgeQueueWorker;
use CORS\Bundle\CdnBundle\Tests\Behat\Service\ValuePlaceholders;
use Pimcore\Cdn\Message\PurgeCdnTagsMessage;
use Pimcore\Cdn\Message\PurgeCdnUrlMessage;
use Pimcore\Cdn\PurgeClientInterface;
use Psr\Container\ContainerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Webmozart\Assert\Assert;

/**
 * Purges as Pimcore makes them. "The CDN purges ..." calls Pimcore's purge client (the registry that selects the
 * client by CDN_PROVIDER, as Pimcore's message handlers and pimcore:cdn:purge do) right in the step; "tries to purge"
 * keeps the exception for the steps after it. "Pimcore queues a purge ..." dispatches Pimcore's purge message, which
 * goes to the purge queue a worker consumes ("the CDN purge queue is consumed").
 *
 * The purge client and the bus come from a locator: creating them reads CDN_PROVIDER, which a scenario sets first.
 */
final class PurgeContext implements Context
{
    private ?\Throwable $failure = null;

    private bool $tried = false;

    public function __construct(
        private ContainerInterface $services,
        private PurgeQueueWorker $worker,
        private ValuePlaceholders $placeholders,
    ) {
    }

    #[When('/^the CDN (purges|tries to purge) the tags? ((?:"[^"]*"(?:, | and )?)+)$/')]
    public function theCdnPurgesTheTags(string $mode, string $tags): void
    {
        $tags = $this->quotedList($tags);
        $this->purge($mode, fn () => $this->purgeClient()->purgeByTags($tags));
    }

    #[When('/^the CDN (purges|tries to purge) the single tag "([^"]*)"$/')]
    public function theCdnPurgesTheSingleTag(string $mode, string $tag): void
    {
        $tag = $this->placeholders->resolve($tag);
        $this->purge($mode, fn () => $this->purgeClient()->purgeByTag($tag));
    }

    #[When('/^the CDN (purges|tries to purge) (\d+) numbered tags "([^"]*)"$/')]
    public function theCdnPurgesNumberedTags(string $mode, int $count, string $pattern): void
    {
        $tags = self::numbered($count, $this->placeholders->resolve($pattern));
        $this->purge($mode, fn () => $this->purgeClient()->purgeByTags($tags));
    }

    #[When('/^the CDN (purges|tries to purge) the URL "([^"]*)"$/')]
    public function theCdnPurgesTheUrl(string $mode, string $url): void
    {
        $this->purge($mode, fn () => $this->purgeClient()->purgeByUrl($url));
    }

    #[Then('the purge succeeded')]
    public function thePurgeSucceeded(): void
    {
        Assert::true($this->tried, 'No purge was tried.');
        Assert::null($this->failure, sprintf('The purge failed: %s', $this->failure?->getMessage()));
    }

    #[Then('the purge failed with the message :message')]
    public function thePurgeFailedWithTheMessage(string $message): void
    {
        Assert::notNull($this->failure, 'The purge did not fail.');
        Assert::same($this->failure->getMessage(), $this->placeholders->resolve($message));
    }

    #[Then('the purge failed with a message containing :text')]
    public function thePurgeFailedWithAMessageContaining(string $text): void
    {
        Assert::notNull($this->failure, 'The purge did not fail.');
        Assert::contains($this->failure->getMessage(), $this->placeholders->resolve($text));
    }

    #[When('/^Pimcore queues a purge of the tags? ((?:"[^"]*"(?:, | and )?)+)$/')]
    public function pimcoreQueuesAPurgeOfTheTags(string $tags): void
    {
        $this->bus()->dispatch(new PurgeCdnTagsMessage($this->quotedList($tags)));
    }

    #[When('Pimcore queues a purge of the URL :url')]
    public function pimcoreQueuesAPurgeOfTheUrl(string $url): void
    {
        $this->bus()->dispatch(new PurgeCdnUrlMessage($url));
    }

    #[When('the CDN purge queue is consumed')]
    public function theCdnPurgeQueueIsConsumed(): void
    {
        $this->worker->consume();
    }

    #[Then('/^the CDN purge queue holds (\d+) messages?$/')]
    public function theCdnPurgeQueueHoldsMessages(int $count): void
    {
        Assert::same($this->worker->count(), $count);
    }

    #[Then('the CDN purge queue is empty')]
    public function theCdnPurgeQueueIsEmpty(): void
    {
        Assert::same($this->worker->count(), 0);
    }

    #[Then('/^the failed CDN purge queue holds (\d+) messages?$/')]
    public function theFailedCdnPurgeQueueHoldsMessages(int $count): void
    {
        Assert::same($this->worker->count(PurgeQueueWorker::FAILED_QUEUE), $count);
    }

    /**
     * @return list<string>
     */
    public static function numbered(int $count, string $pattern): array
    {
        return array_map(static fn (int $n): string => str_replace('{n}', (string) $n, $pattern), range(1, $count));
    }

    private function purge(string $mode, \Closure $purge): void
    {
        $this->tried = true;

        try {
            $purge();
        } catch (\Throwable $e) {
            if ('purges' === $mode) {
                throw $e;
            }

            $this->failure = $e;
        }
    }

    /**
     * @return list<string>
     */
    private function quotedList(string $list): array
    {
        preg_match_all('/"([^"]*)"/', $list, $matches);

        return array_map($this->placeholders->resolve(...), $matches[1]);
    }

    private function purgeClient(): PurgeClientInterface
    {
        /** @var PurgeClientInterface $client */
        $client = $this->services->get('purge_client');

        return $client;
    }

    private function bus(): MessageBusInterface
    {
        /** @var MessageBusInterface $bus */
        $bus = $this->services->get('bus');

        return $bus;
    }
}
