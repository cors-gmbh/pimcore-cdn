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

use Pimcore\Model\Asset;

/**
 * Placeholders in the expected values of a step, for what a scenario cannot know in advance:
 *
 *  - {asset-id:/cdn/logo.png}            the id of the asset the scenario created at that path (also after it was
 *                                        renamed, moved or deleted)
 *  - {path-tag:/var/assets/cdn/logo.png} Pimcore's cache tag of an original asset served at that web path:
 *                                        "asset-path-" and the xxh3 hash of the path
 */
final class ValuePlaceholders
{
    /**
     * @var array<string, int>
     */
    private array $assetIds = [];

    public function rememberAsset(string $path, int $id): void
    {
        $this->assetIds[$path] = $id;
    }

    public function resolve(string $value): string
    {
        return (string) preg_replace_callback(
            '/\{(asset-id|path-tag):([^}]+)\}/',
            fn (array $m): string => match ($m[1]) {
                'asset-id' => (string) $this->assetId($m[2]),
                'path-tag' => 'asset-path-' . hash('xxh3', $m[2]),
            },
            $value,
        );
    }

    /**
     * @param array<mixed> $value
     *
     * @return array<mixed>
     */
    public function resolveArray(array $value): array
    {
        $resolved = [];
        foreach ($value as $key => $item) {
            $resolved[is_string($key) ? $this->resolve($key) : $key] = match (true) {
                is_string($item) => $this->resolve($item),
                is_array($item) => $this->resolveArray($item),
                default => $item,
            };
        }

        return $resolved;
    }

    private function assetId(string $path): int
    {
        if (isset($this->assetIds[$path])) {
            return $this->assetIds[$path];
        }

        $asset = Asset::getByPath($path);
        if (null === $asset) {
            throw new \RuntimeException(sprintf('There is no asset "%s".', $path));
        }

        return (int) $asset->getId();
    }
}
