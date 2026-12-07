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

namespace CORS\Bundle\CdnBundle\Tests\Behat\DependencyInjection;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Makes a service of the bundle public once its extension has defined it (the scenario containers of
 * ScenarioCdnConfiguration read it directly).
 */
final class PublicServicePass implements CompilerPassInterface
{
    public function __construct(
        private string $id,
    ) {
    }

    #[\Override]
    public function process(ContainerBuilder $container): void
    {
        $container->getDefinition($this->id)->setPublic(true);
    }
}
