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

namespace CORS\Bundle\CdnBundle\Tests\Behat\Logging;

use Monolog\Handler\AbstractProcessingHandler;
use Monolog\Level;
use Monolog\LogRecord;
use Monolog\Processor\PsrLogMessageProcessor;

/**
 * Test environment only: a Monolog handler (config/packages/test/cors_cdn.yaml) that keeps the log records of the
 * scenario, with their placeholders interpolated, so the scenarios can check what the bundle logs.
 */
final class LogRecorder extends AbstractProcessingHandler
{
    /**
     * @var list<array{level: string, message: string}>
     */
    private array $records = [];

    public function __construct(
        ) {
        parent::__construct(Level::Debug, true);
        $this->pushProcessor(new PsrLogMessageProcessor(null, true));
    }

    /**
     * @return list<array{level: string, message: string}>
     */
    public function records(): array
    {
        return $this->records;
    }

    #[\Override]
    protected function write(LogRecord $record): void
    {
        $this->records[] = ['level' => strtolower($record->level->getName()), 'message' => $record->message];
    }
}
