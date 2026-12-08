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
use CORS\Bundle\CdnBundle\Tests\Behat\Service\ValuePlaceholders;
use Pimcore\Model\Asset;
use Webmozart\Assert\Assert;

/**
 * The URLs Pimcore gives thumbnails in the frontend: with an image optimizer (CDN_IMAGE_OPTIMIZER), Pimcore's
 * CdnImageThumbnailUrlListener has the optimizer's adapter build them.
 */
final class ThumbnailUrlContext implements Context
{
    public function __construct(
        private ValuePlaceholders $placeholders,
    ) {
    }

    #[Then('the URL of the thumbnail :config of the image :path was :url')]
    public function theUrlOfTheThumbnailWas(string $config, string $path, string $url): void
    {
        Assert::same($this->url($config, $path), $this->placeholders->resolve($url));
    }

    #[Then('the URL of the thumbnail :config of the image :path was one of Pimcore')]
    public function theUrlOfTheThumbnailWasOneOfPimcore(string $config, string $path): void
    {
        $image = $this->image($path);
        $expected = sprintf('%s%d/image-thumb__%d__%s/', $image->getPath(), (int) $image->getId(), (int) $image->getId(), $config);

        Assert::startsWith($this->url($config, $path), $expected);
    }

    #[Then('the URL of the thumbnail :config of the image :path failed with the message :message')]
    public function theUrlOfTheThumbnailFailedWithTheMessage(string $config, string $path, string $message): void
    {
        try {
            $url = $this->url($config, $path);
        } catch (\Throwable $e) {
            Assert::same($e->getMessage(), $message);

            return;
        }

        throw new \RuntimeException(sprintf('The thumbnail got the URL "%s".', $url));
    }

    private function url(string $config, string $path): string
    {
        return $this->image($path)->getThumbnail($config)->getPath(['frontend' => true]);
    }

    private function image(string $path): Asset\Image
    {
        $image = Asset\Image::getByPath($path, ['force' => true]);
        Assert::isInstanceOf($image, Asset\Image::class, sprintf('There is no image "%s".', $path));

        return $image;
    }
}
