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

namespace CORS\Bundle\CdnBundle\Tests\Behat\Http;

/**
 * The names the scenarios use for the APIs the fake network answers for, and their hosts.
 */
final class CdnApi
{
    public const PATTERN = "(Cloudflare|Google Cloud CDN|Google's token endpoint|Azure Front Door|Entra ID|CloudFront|Fastly)";

    private const HOSTS = [
        'Cloudflare' => CdnHttpFake::CLOUDFLARE,
        'Google Cloud CDN' => CdnHttpFake::GOOGLE,
        "Google's token endpoint" => CdnHttpFake::GOOGLE_OAUTH,
        'Azure Front Door' => CdnHttpFake::AZURE,
        'Entra ID' => CdnHttpFake::ENTRA_ID,
        'CloudFront' => CdnHttpFake::CLOUDFRONT,
        'Fastly' => CdnHttpFake::FASTLY,
    ];

    public static function host(string $name): string
    {
        return self::HOSTS[$name] ?? throw new \InvalidArgumentException(sprintf('Unknown API "%s".', $name));
    }

    public static function name(string $host): string
    {
        $name = array_search($host, self::HOSTS, true);

        return false === $name ? $host : $name;
    }
}
