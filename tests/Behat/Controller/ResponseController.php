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

namespace CORS\Bundle\CdnBundle\Tests\Behat\Controller;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Test environment only (config/routes/test/cdn_behat.yaml): a page of the app that answers with the status and the
 * cache headers the request asks for (query parameters "status", "cache-tag", "surrogate-key"), so that the scenarios
 * see what the response listeners make of headers Pimcore itself never sets.
 */
final class ResponseController
{
    public function __invoke(Request $request): Response
    {
        $response = new Response('Page of the scenario', $request->query->getInt('status', 200));

        foreach (['cache-tag' => 'Cache-Tag', 'surrogate-key' => 'Surrogate-Key'] as $parameter => $header) {
            if ($request->query->has($parameter)) {
                $response->headers->set($header, $request->query->getString($parameter));
            }
        }

        return $response;
    }
}
