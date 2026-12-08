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
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Then;
use Behat\Step\When;
use CORS\Bundle\CdnBundle\Tests\Behat\Service\TablePairs;
use CORS\Bundle\CdnBundle\Tests\Behat\Service\ValuePlaceholders;
use Pimcore\Model\Asset;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\TerminableInterface;
use Webmozart\Assert\Assert;

/**
 * Requests to the app as the CDN sends them to the origin: handled by the kernel of the scenario, as main requests,
 * so that every response listener (Pimcore's Surrogate-Key/Cache-Tag listener, the bundle's Cache-Tag rewrite) runs.
 */
final class ResponseContext implements Context
{
    private ?Response $response = null;

    public function __construct(
        private HttpKernelInterface $kernel,
        private ValuePlaceholders $placeholders,
    ) {
    }

    #[When('I request the thumbnail :config of the image :path')]
    public function iRequestTheThumbnailOfTheImage(string $config, string $path): void
    {
        $image = Asset\Image::getByPath($path, ['force' => true]);
        Assert::isInstanceOf($image, Asset\Image::class, sprintf('There is no image "%s".', $path));

        $this->request($image->getThumbnail($config)->getPath(['frontend' => true]));
    }

    #[When('I request :url')]
    public function iRequest(string $url): void
    {
        $this->request($this->placeholders->resolve($url));
    }

    /**
     * Rows: status, Cache-Tag, Surrogate-Key; the page of tests/Behat/Controller/ResponseController.php answers with
     * them.
     */
    #[When('a page of the app answers with:')]
    public function aPageOfTheAppAnswersWith(TableNode $table): void
    {
        $query = [];
        foreach (TablePairs::of($table) as $name => $value) {
            $query[strtolower($name)] = $this->placeholders->resolve($value);
        }

        $this->request('/cdn-behat/response?' . http_build_query($query, '', '&', \PHP_QUERY_RFC3986));
    }

    #[Then('the response status was :status')]
    public function theResponseStatusWas(int $status): void
    {
        Assert::same($this->response()->getStatusCode(), $status, sprintf('The response: %s', $this->describe()));
    }

    #[Then('/^the response header "([^"]+)" was "(.*)"$/')]
    public function theResponseHeaderWas(string $name, string $value): void
    {
        Assert::same($this->response()->headers->get($name), $this->placeholders->resolve($value), sprintf('The response: %s', $this->describe()));
    }

    #[Then('the response had no header :name')]
    public function theResponseHadNoHeader(string $name): void
    {
        Assert::false($this->response()->headers->has($name), sprintf('The response: %s', $this->describe()));
    }

    private function request(string $url): void
    {
        $request = Request::create($url);
        $this->response = $this->kernel->handle($request);

        if ($this->kernel instanceof TerminableInterface) {
            $this->kernel->terminate($request, $this->response);
        }
    }

    private function response(): Response
    {
        return $this->response ?? throw new \LogicException('No step requested anything before.');
    }

    private function describe(): string
    {
        $response = $this->response();

        return sprintf(
            "HTTP %d\nSurrogate-Key: %s\nCache-Tag: %s",
            $response->getStatusCode(),
            $response->headers->get('Surrogate-Key') ?? '(none)',
            $response->headers->get('Cache-Tag') ?? '(none)',
        );
    }
}
