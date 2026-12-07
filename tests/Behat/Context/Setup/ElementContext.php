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

namespace CORS\Bundle\CdnBundle\Tests\Behat\Context\Setup;

use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Hook\AfterScenario;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use CORS\Bundle\CdnBundle\Tests\Behat\Service\ScenarioFiles;
use CORS\Bundle\CdnBundle\Tests\Behat\Service\ValuePlaceholders;
use Pimcore\Config;
use Pimcore\Model\Asset;
use Pimcore\Model\DataObject;
use Pimcore\Model\Document;
use Webmozart\Assert\Assert;

/**
 * Real Pimcore elements and thumbnail configurations, saved, published, renamed and deleted through Pimcore's API, so
 * that Pimcore's own events decide what is purged. Assets are text files or tiny PNG images generated here.
 */
final class ElementContext implements Context
{
    /**
     * @var array<string, mixed>|null
     */
    private ?array $originalAssetConfiguration = null;

    public function __construct(
        private ValuePlaceholders $placeholders,
        private ScenarioFiles $files,
    ) {
    }

    #[Given('there is an asset folder :path')]
    public function thereIsAnAssetFolder(string $path): void
    {
        $folder = Asset\Service::createFolderByPath($path);
        Assert::isInstanceOf($folder, Asset\Folder::class);
        $this->placeholders->rememberAsset($path, (int) $folder->getId());
    }

    #[Given('there is a text asset :path')]
    public function thereIsATextAsset(string $path): void
    {
        $this->createAsset(new Asset\Text(), $path, "Text of the scenario\n");
    }

    #[Given('there is an image asset :path')]
    public function thereIsAnImageAsset(string $path): void
    {
        // A 4x4 PNG
        $image = imagecreatetruecolor(4, 4);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 30, 30));
        ob_start();
        imagepng($image);

        $this->createAsset(new Asset\Image(), $path, (string) ob_get_clean());
    }

    /**
     * assets.frontend_prefixes.thumbnail (and thumbnail_deferred, the prefix of thumbnails not generated yet) of
     * Pimcore's system configuration, for the rest of the scenario.
     */
    #[Given('Pimcore serves the thumbnails below :prefix')]
    public function pimcoreServesTheThumbnailsBelow(string $prefix): void
    {
        $assets = Config::getSystemConfiguration('assets') ?? [];
        Assert::isArray($assets['frontend_prefixes'] ?? null);
        $this->originalAssetConfiguration ??= $assets;
        $assets['frontend_prefixes']['thumbnail'] = $prefix;
        $assets['frontend_prefixes']['thumbnail_deferred'] = $prefix;
        Config::setSystemConfiguration($assets, 'assets');
    }

    /**
     * Only the section the scenario changed is put back: Pimcore loads its system configuration from the container
     * once per process, resolving the environment variables in it (CDN_BASE_URL among them), and the next scenario sets
     * them only after its hooks ran.
     */
    #[AfterScenario]
    public function restoreTheAssetConfiguration(): void
    {
        if (null !== $this->originalAssetConfiguration) {
            Config::setSystemConfiguration($this->originalAssetConfiguration, 'assets');
            $this->originalAssetConfiguration = null;
        }
    }

    #[When('I save the asset :path')]
    public function iSaveTheAsset(string $path): void
    {
        $asset = $this->asset($path);
        if (!$asset instanceof Asset\Folder) {
            $asset->setData($asset->getData() . "Changed\n");
        }
        $asset->save();
    }

    #[When('I save only a new version of the asset :path')]
    public function iSaveOnlyANewVersionOfTheAsset(string $path): void
    {
        $this->asset($path)->saveVersion();
    }

    #[When('I rename the asset :path to :filename')]
    public function iRenameTheAssetTo(string $path, string $filename): void
    {
        $asset = $this->asset($path);
        $asset->setFilename($filename);
        $asset->save();
        $this->rememberTree($asset);
    }

    #[When('I move the asset :path into the folder :folder')]
    public function iMoveTheAssetIntoTheFolder(string $path, string $folder): void
    {
        $asset = $this->asset($path);
        $asset->setParent($this->asset($folder));
        $asset->save();
        $this->rememberTree($asset);
    }

    #[When('I delete the asset :path')]
    public function iDeleteTheAsset(string $path): void
    {
        $this->asset($path)->delete();
    }

    #[Then('the asset :path exists')]
    public function theAssetExists(string $path): void
    {
        Assert::notNull(Asset::getByPath($path), sprintf('There is no asset "%s".', $path));
    }

    #[When('/^I (save|publish|unpublish) the document "([^"]+)"$/')]
    public function iSaveTheDocument(string $action, string $path): void
    {
        $this->save($this->document($path), $action);
    }

    #[When('I delete the document :path')]
    public function iDeleteTheDocument(string $path): void
    {
        $this->document($path)->delete();
    }

    #[Given('there is a data object folder :path')]
    public function thereIsADataObjectFolder(string $path): void
    {
        DataObject\Service::createFolderByPath($path);
    }

    #[When('/^I (save|publish|unpublish) the data object "([^"]+)"$/')]
    public function iSaveTheDataObject(string $action, string $path): void
    {
        $this->save($this->dataObject($path), $action);
    }

    #[When('I delete the data object :path')]
    public function iDeleteTheDataObject(string $path): void
    {
        $this->dataObject($path)->delete();
    }

    /**
     * Columns: item (a transformation of Pimcore: resize, scaleByWidth, scaleByHeight, contain, cover, crop, ...) and
     * arguments (key=value, comma-separated). Optional rows "format", "quality" and "high resolution" set the
     * configuration's own options.
     */
    #[Given('there is an image thumbnail configuration :name with:')]
    public function thereIsAnImageThumbnailConfigurationWith(string $name, TableNode $table): void
    {
        $config = new Asset\Image\Thumbnail\Config();
        $config->setName($name);

        foreach ($table->getHash() as $row) {
            $arguments = self::arguments($row['arguments']);
            match ($row['item']) {
                'format' => $config->setFormat((string) $arguments['value']),
                'quality' => $config->setQuality((int) $arguments['value']),
                'high resolution' => $config->setHighResolution((float) $arguments['value']),
                default => $config->addItem($row['item'], $arguments),
            };
        }

        $this->saveThumbnailConfiguration($config, 'image');
    }

    #[Given('/^there is an? (image|video) thumbnail configuration "([^"]+)"$/')]
    public function thereIsAThumbnailConfiguration(string $type, string $name): void
    {
        if ('video' === $type) {
            $config = new Asset\Video\Thumbnail\Config();
            $config->setName($name);
            $config->addItem('scaleByWidth', ['width' => 320]);
        } else {
            $config = new Asset\Image\Thumbnail\Config();
            $config->setName($name);
            $config->addItem('scaleByWidth', ['width' => 2]);
        }

        $this->saveThumbnailConfiguration($config, $type);
    }

    #[When('/^I (save|delete) the (image|video) thumbnail configuration "([^"]+)"$/')]
    public function iSaveTheThumbnailConfiguration(string $action, string $type, string $name): void
    {
        $config = 'video' === $type ? Asset\Video\Thumbnail\Config::getByName($name) : Asset\Image\Thumbnail\Config::getByName($name);
        Assert::notNull($config, sprintf('There is no %s thumbnail configuration "%s".', $type, $name));

        'delete' === $action ? $config->delete() : $config->save();
    }

    private function createAsset(Asset $asset, string $path, string $data): void
    {
        $parent = Asset\Service::createFolderByPath(dirname($path));
        $asset->setParent($parent);
        $asset->setFilename(basename($path));
        $asset->setData($data);
        $asset->save();

        $this->placeholders->rememberAsset($path, (int) $asset->getId());

        // The folders it was put in, created on the way if needed
        for ($folder = $parent; null !== $folder && 1 !== $folder->getId(); $folder = $folder->getParent()) {
            $this->placeholders->rememberAsset((string) $folder->getRealFullPath(), (int) $folder->getId());
        }
    }

    private function saveThumbnailConfiguration(Asset\Image\Thumbnail\Config|Asset\Video\Thumbnail\Config $config, string $type): void
    {
        $this->files->addThumbnailConfiguration($type, $config->getName());
        $config->save();
    }

    /**
     * The ids of an asset (and its descendants) under their new paths; the old paths keep theirs.
     */
    private function rememberTree(Asset $asset): void
    {
        $this->placeholders->rememberAsset((string) $asset->getRealFullPath(), (int) $asset->getId());

        if ($asset instanceof Asset\Folder) {
            $list = new Asset\Listing();
            $list->setCondition('path LIKE ?', [$asset->getRealFullPath() . '/%']);
            foreach ($list->getAssets() as $child) {
                $this->placeholders->rememberAsset((string) $child->getRealFullPath(), (int) $child->getId());
            }
        }
    }

    private function save(Document\PageSnippet|DataObject\AbstractObject $element, string $action): void
    {
        if ('save' !== $action) {
            Assert::isInstanceOfAny($element, [Document\PageSnippet::class, DataObject\Concrete::class], sprintf('%s cannot be published.', $element->getRealFullPath()));
            $element->setPublished('publish' === $action);
        }

        $element->save();
    }

    private function asset(string $path): Asset
    {
        $asset = Asset::getByPath($path, ['force' => true]);
        Assert::notNull($asset, sprintf('There is no asset "%s".', $path));

        return $asset;
    }

    private function document(string $path): Document\PageSnippet
    {
        $document = Document::getByPath($path, ['force' => true]);
        Assert::isInstanceOf($document, Document\PageSnippet::class, sprintf('There is no page or snippet "%s".', $path));

        return $document;
    }

    private function dataObject(string $path): DataObject\AbstractObject
    {
        $object = DataObject::getByPath($path, ['force' => true]);
        Assert::isInstanceOf($object, DataObject\AbstractObject::class, sprintf('There is no data object "%s".', $path));

        return $object;
    }

    /**
     * @return array<string, string>
     */
    private static function arguments(string $arguments): array
    {
        $parsed = [];
        foreach (array_filter(array_map('trim', explode(',', $arguments))) as $pair) {
            [$key, $value] = array_map('trim', explode('=', $pair, 2)) + [1 => ''];
            $parsed[$key] = $value;
        }

        return $parsed;
    }
}
