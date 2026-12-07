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
use Behat\Gherkin\Node\PyStringNode;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Then;
use CORS\Bundle\CdnBundle\Tests\Behat\Http\CdnApi;
use CORS\Bundle\CdnBundle\Tests\Behat\Http\CdnHttpFake;
use CORS\Bundle\CdnBundle\Tests\Behat\Http\RecordedRequest;
use CORS\Bundle\CdnBundle\Tests\Behat\Service\GoogleServiceAccount;
use CORS\Bundle\CdnBundle\Tests\Behat\Service\TablePairs;
use CORS\Bundle\CdnBundle\Tests\Behat\Service\ValuePlaceholders;
use Pimcore\Model\Asset;
use Webmozart\Assert\Assert;

/**
 * The requests that would have gone out to the CDN APIs (recorded by CdnHttpFake): how many, in which order, and what
 * each of them carried. "Its ..." refers to the request named by the step before.
 */
final class CdnRequestContext implements Context
{
    private ?RecordedRequest $request = null;

    public function __construct(
        private CdnHttpFake $http,
        private ValuePlaceholders $placeholders,
        private GoogleServiceAccount $googleServiceAccount,
    ) {
    }

    #[Then('no request went to any CDN API')]
    public function noRequestWentToAnyCdnApi(): void
    {
        self::assertSameValues($this->describe($this->http->requests()), []);
    }

    #[Then('/^no request went to ' . CdnApi::PATTERN . '$/')]
    public function noRequestWentTo(string $api): void
    {
        self::assertSameValues($this->describe($this->http->requests(CdnApi::host($api))), []);
    }

    #[Then('/^' . CdnApi::PATTERN . ' received (\d+) requests?$/')]
    public function receivedRequests(string $api, int $count): void
    {
        $requests = $this->http->requests(CdnApi::host($api));
        Assert::count($requests, $count, sprintf("%s received %d requests:\n%s", $api, count($requests), implode("\n", $this->describe($requests))));
    }

    #[Then('/^request (\d+) to ' . CdnApi::PATTERN . ' was "([A-Z]+) ([^"]+)"$/')]
    public function requestWas(int $number, string $api, string $method, string $url): void
    {
        $requests = $this->http->requests(CdnApi::host($api));
        Assert::keyExists($requests, $number - 1, sprintf('%s received %d requests only.', $api, count($requests)));

        $this->request = $requests[$number - 1];
        Assert::same($this->request->describe(), $method . ' ' . $this->placeholders->resolve($url));
    }

    #[Then('/^the request to ' . CdnApi::PATTERN . ' was "([A-Z]+) ([^"]+)"$/')]
    public function theRequestWas(string $api, string $method, string $url): void
    {
        $this->receivedRequests($api, 1);
        $this->requestWas(1, $api, $method, $url);
    }

    #[Then('its header :name was :value')]
    public function itsHeaderWas(string $name, string $value): void
    {
        Assert::same($this->request()->header($name), $this->placeholders->resolve($value));
    }

    #[Then('its JSON body was:')]
    public function itsJsonBodyWas(PyStringNode $json): void
    {
        $expected = json_decode($json->getRaw(), true, 512, \JSON_THROW_ON_ERROR);
        Assert::isArray($expected);

        Assert::same(
            self::pretty($this->request()->json()),
            self::pretty($this->placeholders->resolveArray($expected)),
        );
    }

    #[Then('its body was empty')]
    public function itsBodyWasEmpty(): void
    {
        Assert::same($this->request()->body, '');
    }

    #[Then('its form fields were:')]
    public function itsFormFieldsWere(TableNode $fields): void
    {
        $expected = array_map($this->placeholders->resolve(...), TablePairs::of($fields));
        self::assertSameValues($this->request()->form(), $expected);
    }

    #[Then('its form fields were, besides the assertion:')]
    public function itsFormFieldsWereBesidesTheAssertion(TableNode $fields): void
    {
        $form = $this->request()->form();
        unset($form['assertion']);
        self::assertSameValues($form, TablePairs::of($fields));
    }

    #[Then('its assertion was a JWT of the service account :email for the scope :scope, signed with its key')]
    public function itsAssertionWasAJwtOfTheServiceAccount(string $email, string $scope): void
    {
        $jwt = $this->request()->form()['assertion'] ?? null;
        Assert::string($jwt, 'The request carried no assertion.');

        $parts = explode('.', $jwt);
        Assert::count($parts, 3, 'The assertion is no JWT.');
        [$header, $payload, $signature] = $parts;

        $decode = static fn (string $part): string => (string) base64_decode(strtr($part, '-_', '+/'), true);
        $jwtHeader = json_decode($decode($header), true, 512, \JSON_THROW_ON_ERROR);
        Assert::isArray($jwtHeader);
        Assert::same($jwtHeader['alg'] ?? null, 'RS256');

        $claims = json_decode($decode($payload), true, 512, \JSON_THROW_ON_ERROR);
        Assert::isArray($claims);
        Assert::same($claims['iss'] ?? null, $email);
        Assert::same($claims['scope'] ?? null, $scope);
        Assert::same($claims['aud'] ?? null, 'https://oauth2.googleapis.com/token');

        Assert::same(
            openssl_verify($header . '.' . $payload, $decode($signature), $this->googleServiceAccount->publicKey(), \OPENSSL_ALGO_SHA256),
            1,
            'The assertion is not signed with the key of the service account.',
        );
    }

    #[Then('/^it was signed with AWS Signature Version 4 for the access key "([^"]+)", the region "([^"]+)" and the service "([^"]+)"$/')]
    public function itWasSignedWithAwsSignatureVersion4(string $accessKey, string $region, string $service): void
    {
        $pattern = sprintf(
            '~^AWS4-HMAC-SHA256 Credential=%s/\d{8}/%s/%s/aws4_request, SignedHeaders=[a-z0-9;-]+, Signature=[0-9a-f]{64}$~',
            preg_quote($accessKey, '~'),
            preg_quote($region, '~'),
            preg_quote($service, '~'),
        );

        Assert::regex((string) $this->request()->header('Authorization'), $pattern);
        Assert::notEmpty($this->request()->header('X-Amz-Date'));
    }

    #[Then('it invalidated the paths:')]
    public function itInvalidatedThePaths(TableNode $paths): void
    {
        $invalidation = $this->request()->cloudFrontInvalidation();
        $expected = array_map($this->placeholders->resolve(...), array_column($paths->getRows(), 0));

        self::assertSameValues($invalidation['items'], $expected);
        Assert::same($invalidation['quantity'], count($expected));
        Assert::startsWith($invalidation['callerReference'], 'pimcore-cdn-');
    }

    /**
     * The URL Pimcore gives the thumbnail of the asset (as the browser requests it, with Pimcore's frontend prefix)
     * matches a path pattern ("/prefix/*") of the request named before.
     */
    #[Then('/^its paths cover the URL of the thumbnail "([^"]+)" of the image "([^"]+)"$/')]
    public function itsPathsCoverTheUrlOfTheThumbnail(string $config, string $path): void
    {
        $image = Asset\Image::getByPath($path, ['force' => true]);
        Assert::isInstanceOf($image, Asset\Image::class, sprintf('There is no image "%s".', $path));
        $url = $image->getThumbnail($config)->getPath(['frontend' => true]);

        $patterns = $this->purgedItems($this->request());
        $covering = array_filter(
            $patterns,
            static fn (string $pattern): bool => str_ends_with($pattern, '*') && str_starts_with($url, substr($pattern, 0, -1)),
        );

        Assert::notEmpty($covering, sprintf('None of the paths %s covers the thumbnail URL "%s".', json_encode($patterns, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE), $url));
    }

    #[Then('the requests went out in this order:')]
    public function theRequestsWentOutInThisOrder(TableNode $table): void
    {
        $expected = [];
        foreach ($table->getHash() as $row) {
            $expected[] = $row['api'] . ': ' . $this->placeholders->resolve($row['request']);
        }

        self::assertSameValues($this->describe($this->http->requests()), $expected);
    }

    /**
     * The tags (Cloudflare, Google), paths (Azure, CloudFront) or keys (Fastly) of every purge request to an API, in
     * the order of the requests; together they must be the items "1" to "n" of the pattern, each once.
     */
    #[Then('/^the purge requests to ' . CdnApi::PATTERN . ' carried the (\d+) items "([^"]+)" in batches of ((?:\d+(?:, | and )?)+)$/')]
    public function thePurgeRequestsCarriedTheItemsInBatchesOf(string $api, int $count, string $pattern, string $batches): void
    {
        preg_match_all('/\d+/', $batches, $sizes);
        $expectedSizes = array_map('intval', $sizes[0]);

        $items = array_map(fn (RecordedRequest $r): array => $this->purgedItems($r), $this->purgeRequests($api));

        self::assertSameValues(array_map('count', $items), $expectedSizes);
        self::assertSameValues(array_merge(...$items), PurgeContext::numbered($count, $pattern));
    }

    /**
     * @return list<RecordedRequest>
     */
    private function purgeRequests(string $api): array
    {
        return array_values(array_filter(
            $this->http->requests(CdnApi::host($api)),
            static fn (RecordedRequest $r): bool => 'POST' === $r->method,
        ));
    }

    /**
     * @return list<string>
     */
    private function purgedItems(RecordedRequest $request): array
    {
        /** @var list<string> $items */
        $items = match ($request->host) {
            CdnHttpFake::CLOUDFLARE => $request->json()['tags'] ?? [],
            CdnHttpFake::GOOGLE => $request->json()['cacheTags'] ?? [],
            CdnHttpFake::AZURE => $request->json()['contentPaths'] ?? [],
            CdnHttpFake::CLOUDFRONT => $request->cloudFrontInvalidation()['items'],
            CdnHttpFake::FASTLY => explode(' ', (string) $request->header('Surrogate-Key')),
            default => throw new \LogicException(sprintf('%s is no purge request.', $request->describe())),
        };

        return $items;
    }

    private function request(): RecordedRequest
    {
        return $this->request ?? throw new \LogicException('No step named a request before.');
    }

    /**
     * @param list<RecordedRequest> $requests
     *
     * @return list<string>
     */
    private function describe(array $requests): array
    {
        return array_map(static fn (RecordedRequest $r): string => CdnApi::name($r->host) . ': ' . $r->describe(), $requests);
    }

    /**
     * @param array<mixed> $value
     */
    private static function pretty(array $value): string
    {
        return (string) json_encode($value, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES);
    }

    /**
     * Assert::same() with both values in the message, which Webmozart leaves out for arrays.
     */
    private static function assertSameValues(mixed $actual, mixed $expected): void
    {
        $json = static fn (mixed $value): string => (string) json_encode($value, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);

        Assert::same($actual, $expected, sprintf("Expected:\n%s\nGot:\n%s", $json($expected), $json($actual)));
    }
}
