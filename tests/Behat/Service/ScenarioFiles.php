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

use Symfony\Component\Filesystem\Filesystem;

/**
 * Files of a scenario (credential files of the SDKs) in a directory of its own below the kernel cache dir, and the
 * thumbnail configurations it created. Both are removed after the scenario (Hook\CdnContext).
 */
final class ScenarioFiles
{
    private string $directory;

    /**
     * @var list<array{0: string, 1: string}>
     */
    private array $thumbnailConfigurations = [];

    public function __construct(
        string $cacheDir,
    ) {
        $this->directory = $cacheDir . '/cdn_behat_scenario';
    }

    public function path(string $name): string
    {
        return $this->directory . '/' . $name;
    }

    public function write(string $name, string $content): string
    {
        $path = $this->path($name);
        (new Filesystem())->dumpFile($path, $content);

        return $path;
    }

    public function addThumbnailConfiguration(string $type, string $name): void
    {
        $this->thumbnailConfigurations[] = [$type, $name];
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    public function thumbnailConfigurations(): array
    {
        return $this->thumbnailConfigurations;
    }

    public function remove(): void
    {
        (new Filesystem())->remove($this->directory);
        $this->thumbnailConfigurations = [];
    }
}
