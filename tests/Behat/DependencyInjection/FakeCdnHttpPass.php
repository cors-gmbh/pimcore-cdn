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

use Aws\CloudFront\CloudFrontClient;
use GuzzleHttp\ClientInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Test environment only (Kernel::build()): hands the purge clients the Guzzle client of CdnHttpFake instead of
 * Pimcore's. Every service tagged `pimcore.cdn.purge_client` whose constructor takes a Guzzle client gets it as
 * `$httpClient` (the bundle's Cloudflare, Google and Azure clients, Pimcore's Fastly client), and the AWS SDK client
 * the CloudFront purge client is built with gets the SDK's own Guzzle handler on top of it as `http_handler`. Nothing
 * else of the definitions changes: the clients, their configuration, the SDK (serialisation, signing, retries) and
 * Guzzle's middleware run as in production. Google's auth library is pointed at the same client by
 * CdnContext::fakeTheNetwork().
 */
final class FakeCdnHttpPass implements CompilerPassInterface
{
    public const HTTP_CLIENT = 'cdn_behat.http_client';

    public const AWS_HTTP_HANDLER = 'cdn_behat.aws_http_handler';

    #[\Override]
    public function process(ContainerBuilder $container): void
    {
        foreach (array_keys($container->findTaggedServiceIds('pimcore.cdn.purge_client')) as $id) {
            $definition = $container->getDefinition($id);
            $class = $container->getParameterBag()->resolveValue($definition->getClass() ?? $id);
            $reflection = is_string($class) ? $container->getReflectionClass($class, false) : null;
            $constructor = $reflection?->getConstructor();

            foreach ($constructor?->getParameters() ?? [] as $parameter) {
                $type = $parameter->getType();
                $typeName = $type instanceof \ReflectionNamedType ? $type->getName() : null;

                if (ClientInterface::class === $typeName) {
                    $definition->setArgument('$' . $parameter->getName(), new Reference(self::HTTP_CLIENT));
                }

                if (CloudFrontClient::class === $typeName) {
                    $this->fakeCloudFront($container, $definition->getArgument('$' . $parameter->getName()));
                }
            }
        }
    }

    private function fakeCloudFront(ContainerBuilder $container, mixed $sdkClient): void
    {
        if (!$sdkClient instanceof Reference) {
            throw new \LogicException('The CloudFront purge client is expected to get the SDK client as a service reference.');
        }

        $sdk = $container->findDefinition((string) $sdkClient);
        $arguments = $sdk->getArguments();
        $options = $arguments[0] ?? [];
        if (!is_array($options)) {
            throw new \LogicException('The CloudFront SDK client is expected to get its options as an array.');
        }

        $options['http_handler'] = new Reference(self::AWS_HTTP_HANDLER);
        $sdk->replaceArgument(0, $options);
    }
}
