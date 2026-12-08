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

use CORS\Bundle\CdnBundle\CORSCdnBundle;
use CORS\Bundle\CdnBundle\Tests\Behat\DependencyInjection\FakeCdnHttpPass;
use Pimcore\HttpKernel\BundleCollection\BundleCollection;
use Pimcore\Kernel as PimcoreKernel;
use Symfony\Component\DependencyInjection\ContainerBuilder;

class Kernel extends PimcoreKernel
{
    public function registerBundlesToCollection(BundleCollection $collection): void
    {
        // The bundle under development is always on; everything else (Studio,
        // generic data index, …) is registered through config/bundles.php.
        $collection->addBundle(new CORSCdnBundle());
    }

    #[\Override]
    protected function build(ContainerBuilder $container): void
    {
        parent::build($container);

        // Behat runs (test environment) only: the purge clients talk to a fake network instead of the CDN APIs
        // (tests/Behat/DependencyInjection/FakeCdnHttpPass.php, docs/running-the-tests.md).
        if ('test' === $this->getEnvironment()) {
            $container->addCompilerPass(new FakeCdnHttpPass());
        }
    }

    #[\Override]
    public function boot(): void
    {
        parent::boot();

        // FriendsOfBehat creates the kernel itself, so the Behat contexts only see
        // \Pimcore::getContainer() when the kernel registers itself here.
        \Pimcore::setKernel($this);
    }
}
