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

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;

/**
 * Test environment only: the network of the purge clients. It is the transport handler at the bottom of a Guzzle
 * client built exactly like a default one (HandlerStack::create(), so redirects, body preparation and the http_errors
 * middleware stay Guzzle's), and that client is what the purge clients, Google's auth library and the AWS SDK send
 * their requests through (see FakeCdnHttpPass). Nothing leaves the process: every request is recorded and answered
 * here, with what a scenario scripted for its host or with the answer a working CDN API gives. A request to any other
 * host fails.
 */
final class CdnHttpFake
{
    public const CLOUDFLARE = 'api.cloudflare.com';

    public const GOOGLE = 'compute.googleapis.com';

    public const GOOGLE_OAUTH = 'oauth2.googleapis.com';

    public const AZURE = 'management.azure.com';

    public const ENTRA_ID = 'login.microsoftonline.com';

    public const CLOUDFRONT = 'cloudfront.amazonaws.com';

    public const FASTLY = 'api.fastly.com';

    /**
     * @var list<RecordedRequest>
     */
    private array $requests = [];

    /**
     * @var array<string, list<array{status: int, body: string, headers: array<string, string>}|'timeout'>>
     */
    private array $scripted = [];

    /**
     * @var array<string, array{status: int, body: string, headers: array<string, string>}|'timeout'>
     */
    private array $persistent = [];

    /**
     * @var array<string, int>
     */
    private array $tokens = [];

    private ?ClientInterface $client = null;

    /**
     * The Guzzle client of the purge clients: a default client whose transport is this fake.
     */
    public function client(): ClientInterface
    {
        return $this->client ??= new Client(['handler' => HandlerStack::create($this)]);
    }

    /**
     * @param array<string, mixed> $options
     */
    public function __invoke(RequestInterface $request, array $options): PromiseInterface
    {
        $recorded = RecordedRequest::fromRequest($request);
        $this->requests[] = $recorded;
        $host = $recorded->host;

        $answer = null;
        if (isset($this->scripted[$host]) && [] !== $this->scripted[$host]) {
            $answer = array_shift($this->scripted[$host]);
        } elseif (isset($this->persistent[$host])) {
            $answer = $this->persistent[$host];
        }

        $answer ??= $this->defaultAnswer($host);

        if ('timeout' === $answer) {
            return Create::rejectionFor(new ConnectException(
                'cURL error 28: Operation timed out after 30000 milliseconds with 0 bytes received',
                $request,
                null,
                ['errno' => 28],
            ));
        }

        return Create::promiseFor(new Response($answer['status'], $answer['headers'], $answer['body']));
    }

    /**
     * @param array<string, string> $headers
     */
    public function answerNext(string $host, int $times, int $status, string $body = '', array $headers = []): void
    {
        for ($i = 0; $i < $times; ++$i) {
            $this->scripted[$host][] = ['status' => $status, 'body' => $body, 'headers' => $headers];
        }
    }

    /**
     * @param array<string, string> $headers
     */
    public function answerAlways(string $host, int $status, string $body = '', array $headers = []): void
    {
        $this->persistent[$host] = ['status' => $status, 'body' => $body, 'headers' => $headers];
    }

    public function timeOutNext(string $host, int $times): void
    {
        for ($i = 0; $i < $times; ++$i) {
            $this->scripted[$host][] = 'timeout';
        }
    }

    /**
     * @return list<RecordedRequest>
     */
    public function requests(?string $host = null): array
    {
        if (null === $host) {
            return $this->requests;
        }

        return array_values(array_filter($this->requests, static fn (RecordedRequest $r): bool => $r->host === $host));
    }

    /**
     * What the API of a working CDN answers.
     *
     * @return array{status: int, body: string, headers: array<string, string>}
     */
    private function defaultAnswer(string $host): array
    {
        $json = static fn (int $status, array $body): array => [
            'status' => $status,
            'body' => json_encode($body, \JSON_THROW_ON_ERROR),
            'headers' => ['Content-Type' => 'application/json'],
        ];

        return match ($host) {
            self::CLOUDFLARE => $json(200, ['success' => true, 'errors' => [], 'messages' => [], 'result' => ['id' => 'behat']]),
            self::GOOGLE => $json(200, ['kind' => 'compute#operation', 'name' => 'operation-behat', 'status' => 'DONE']),
            self::GOOGLE_OAUTH => $json(200, ['access_token' => $this->token('google'), 'expires_in' => 3599, 'token_type' => 'Bearer']),
            self::ENTRA_ID => $json(200, ['token_type' => 'Bearer', 'expires_in' => 3599, 'access_token' => $this->token('azure')]),
            self::AZURE => ['status' => 202, 'body' => '', 'headers' => []],
            self::FASTLY => $json(200, ['status' => 'ok']),
            self::CLOUDFRONT => [
                'status' => 201,
                'headers' => [
                    'Content-Type' => 'text/xml',
                    'Location' => 'https://cloudfront.amazonaws.com/2020-05-31/distribution/BEHAT/invalidation/IBEHAT',
                ],
                'body' => '<?xml version="1.0" encoding="UTF-8"?>'
                    . '<Invalidation xmlns="http://cloudfront.amazonaws.com/doc/2020-05-31/">'
                    . '<Id>IBEHAT</Id><Status>InProgress</Status><CreateTime>2026-12-07T12:00:00Z</CreateTime>'
                    . '</Invalidation>',
            ],
            default => throw new \LogicException(sprintf('Unexpected request to "%s": the scenarios talk to the known CDN APIs only.', $host)),
        };
    }

    /**
     * Every token a fake token endpoint hands out is a new one: "<provider>-access-token-<n>".
     */
    private function token(string $provider): string
    {
        $this->tokens[$provider] = ($this->tokens[$provider] ?? 0) + 1;

        return sprintf('%s-access-token-%d', $provider, $this->tokens[$provider]);
    }
}
