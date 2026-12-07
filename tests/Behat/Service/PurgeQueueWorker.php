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

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\HttpKernel\KernelInterface;
use Webmozart\Assert\Assert;

/**
 * A worker of Pimcore's CDN purge queue inside the Behat process: `messenger:consume pimcore_cdn_purge` until the
 * queue is empty, so Pimcore's message handlers call the purge clients exactly as in a worker, failed purges are
 * retried by Messenger and end in `pimcore_cdn_purge_failed` after the last retry.
 */
final class PurgeQueueWorker
{
    public const string QUEUE = 'pimcore_cdn_purge';

    public const string FAILED_QUEUE = 'pimcore_cdn_purge_failed';

    public function __construct(
        private KernelInterface $kernel,
        private Connection $connection,
    ) {
    }

    public function count(string $queue = self::QUEUE): int
    {
        $count = $this->connection->fetchOne(
            'SELECT COUNT(*) FROM messenger_messages WHERE queue_name = ? AND delivered_at IS NULL',
            [$queue],
        );
        Assert::numeric($count);

        return (int) $count;
    }

    public function purge(): void
    {
        $this->connection->executeStatement(
            'DELETE FROM messenger_messages WHERE queue_name IN (?, ?)',
            [self::QUEUE, self::FAILED_QUEUE],
        );
    }

    /**
     * @return string the output of the worker
     */
    public function consume(): string
    {
        $application = new Application($this->kernel);
        $application->setAutoExit(false);
        $output = new BufferedOutput();

        // A failed message comes back to the queue as its retry, hence the loop.
        for ($round = 0; ($count = $this->count()) > 0; ++$round) {
            if ($round === 20) {
                throw new \RuntimeException(sprintf("The CDN purge queue does not get empty:\n%s", $output->fetch()));
            }

            IsolatedConsole::run($application, new ArrayInput([
                'command' => 'messenger:consume',
                'receivers' => [self::QUEUE],
                '--limit' => $count,
                '--time-limit' => 60,
                '--no-reset' => true,
            ]), $output);
        }

        return $output->fetch();
    }
}
