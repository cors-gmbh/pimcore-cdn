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
use CORS\Bundle\CdnBundle\Tests\Behat\Logging\LogRecorder;
use CORS\Bundle\CdnBundle\Tests\Behat\Service\ValuePlaceholders;
use Webmozart\Assert\Assert;

/**
 * What was logged during the scenario (LogRecorder, placeholders of the messages interpolated).
 */
final class LogContext implements Context
{
    public function __construct(
        private LogRecorder $recorder,
        private ValuePlaceholders $placeholders,
    ) {
    }

    #[Then('/^(?:the|an?) (debug|info|notice|warning|error|critical) ["\'](.+)["\'] was logged$/')]
    public function wasLogged(string $level, string $message): void
    {
        $message = $this->placeholders->resolve($message);

        Assert::true(
            in_array(['level' => $level, 'message' => $message], $this->recorder->records(), true),
            sprintf("No %s \"%s\" was logged. The log:\n%s", $level, $message, $this->log()),
        );
    }

    #[Then('/^(?:the|an?) (debug|info|notice|warning|error|critical) starting with ["\'](.+)["\'] was logged$/')]
    public function wasLoggedStartingWith(string $level, string $start): void
    {
        $start = $this->placeholders->resolve($start);
        $matching = array_filter(
            $this->recorder->records(),
            static fn (array $r): bool => $r['level'] === $level && str_starts_with($r['message'], $start),
        );

        Assert::notEmpty($matching, sprintf("No %s starting with \"%s\" was logged. The log:\n%s", $level, $start, $this->log()));
    }

    #[Then('/^(?:the|an?) (debug|info|notice|warning|error|critical) ["\'](.+)["\'] was logged (\d+) times$/')]
    public function wasLoggedTimes(string $level, string $message, int $times): void
    {
        $message = $this->placeholders->resolve($message);
        $count = count(array_filter(
            $this->recorder->records(),
            static fn (array $r): bool => $r === ['level' => $level, 'message' => $message],
        ));

        Assert::same($count, $times, sprintf("The log:\n%s", $this->log()));
    }

    #[Then('/^no (warning|error) was logged$/')]
    public function noWasLogged(string $level): void
    {
        $records = array_filter($this->recorder->records(), static fn (array $r): bool => $r['level'] === $level);

        Assert::same(array_values($records), [], sprintf("The log:\n%s", $this->log()));
    }

    private function log(): string
    {
        return implode("\n", array_map(static fn (array $r): string => $r['level'] . ': ' . $r['message'], $this->recorder->records()));
    }
}
