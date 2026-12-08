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

use Behat\Gherkin\Node\TableNode;

/**
 * A two-column table of a step (name | value) as a map.
 */
final class TablePairs
{
    /**
     * @return array<string, string>
     */
    public static function of(TableNode $table): array
    {
        $pairs = [];
        foreach ($table->getRows() as $row) {
            if (2 !== count($row)) {
                throw new \InvalidArgumentException(sprintf('Expected rows of two columns (name | value), got %d.', count($row)));
            }

            $pairs[(string) $row[0]] = (string) $row[1];
        }

        return $pairs;
    }
}
