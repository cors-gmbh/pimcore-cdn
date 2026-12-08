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

use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Environment variables of a scenario. Pimcore selects the CDN provider with CDN_PROVIDER, and the bundle reads every
 * credential from an environment variable by default; the SDKs read theirs (GOOGLE_APPLICATION_CREDENTIALS,
 * AWS_ACCESS_KEY_ID, ...) with getenv(). A variable is set in $_ENV, $_SERVER and the process environment, and every
 * variable a scenario touched is restored after it.
 *
 * The container resolves an `%env()%` parameter when it creates the first service that needs it and keeps the value
 * for its lifetime; FriendsOfBehat gives every scenario a container of its own. Setting a variable that this
 * container has already resolved would silently have no effect, so that fails instead.
 */
final class ScenarioEnvironment
{
    /**
     * @var array<string, array{env: mixed, server: mixed, getenv: string|false, inEnv: bool, inServer: bool}>
     */
    private static array $saved = [];

    public function __construct(
        private KernelInterface $kernel,
    ) {
    }

    public function set(string $name, ?string $value): void
    {
        $this->assertNotResolvedYet($name, $value);

        if (!array_key_exists($name, self::$saved)) {
            self::$saved[$name] = [
                'env' => $_ENV[$name] ?? null,
                'server' => $_SERVER[$name] ?? null,
                'getenv' => getenv($name),
                'inEnv' => array_key_exists($name, $_ENV),
                'inServer' => array_key_exists($name, $_SERVER),
            ];
        }

        if (null === $value) {
            unset($_ENV[$name], $_SERVER[$name]);
            putenv($name);

            return;
        }

        $_ENV[$name] = $_SERVER[$name] = $value;
        putenv($name . '=' . $value);
    }

    public function get(string $name): string
    {
        $value = $_ENV[$name] ?? $_SERVER[$name] ?? getenv($name);

        return is_string($value) ? $value : '';
    }

    /**
     * Static on purpose: the variables are process state and outlive the container of the scenario.
     */
    public static function restore(): void
    {
        foreach (self::$saved as $name => $value) {
            if ($value['inEnv']) {
                $_ENV[$name] = $value['env'];
            } else {
                unset($_ENV[$name]);
            }

            if ($value['inServer']) {
                $_SERVER[$name] = $value['server'];
            } else {
                unset($_SERVER[$name]);
            }

            putenv(false === $value['getenv'] ? $name : $name . '=' . $value['getenv']);
        }

        self::$saved = [];
    }

    private function assertNotResolvedYet(string $name, ?string $value): void
    {
        $container = $this->kernel->getContainer();
        if (!$container instanceof Container) {
            return;
        }

        $envCache = (new \ReflectionProperty(Container::class, 'envCache'))->getValue($container);
        if (!is_array($envCache) || !array_key_exists($name, $envCache) || $envCache[$name] === $value) {
            return;
        }

        throw new \LogicException(sprintf(
            'The container of this scenario already resolved %s (as "%s"), so setting it now would have no effect. '
            . 'Set it before the step that first uses it.',
            $name,
            is_scalar($envCache[$name]) ? (string) $envCache[$name] : get_debug_type($envCache[$name]),
        ));
    }
}
