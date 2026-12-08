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

use Psr\Http\Message\RequestInterface;

/**
 * A request as it would have gone out: method, URL, headers and body, read once (the body stream is rewound).
 */
final class RecordedRequest
{
    /**
     * @param array<string, string> $headers lower-cased names, values joined with ", "
     */
    private function __construct(
        public readonly string $method,
        public readonly string $url,
        public readonly string $host,
        public readonly array $headers,
        public readonly string $body,
    ) {
    }

    public static function fromRequest(RequestInterface $request): self
    {
        $headers = [];
        foreach ($request->getHeaders() as $name => $values) {
            $headers[strtolower((string) $name)] = implode(', ', $values);
        }

        $stream = $request->getBody();
        $body = (string) $stream;
        if ($stream->isSeekable()) {
            $stream->rewind();
        }

        return new self(
            $request->getMethod(),
            (string) $request->getUri(),
            $request->getUri()->getHost(),
            $headers,
            $body,
        );
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    /**
     * @return array<mixed>
     */
    public function json(): array
    {
        $decoded = json_decode($this->body, true, 512, \JSON_THROW_ON_ERROR);
        if (!is_array($decoded)) {
            throw new \RuntimeException(sprintf('The body of %s %s is no JSON object: %s', $this->method, $this->url, $this->body));
        }

        return $decoded;
    }

    /**
     * @return array<string, mixed>
     */
    public function form(): array
    {
        parse_str($this->body, $form);

        /** @var array<string, mixed> $form */
        return $form;
    }

    /**
     * The invalidation paths of a CloudFront CreateInvalidation request.
     *
     * @return array{callerReference: string, quantity: int, items: list<string>}
     */
    public function cloudFrontInvalidation(): array
    {
        $xml = simplexml_load_string($this->body);
        if (false === $xml) {
            throw new \RuntimeException(sprintf('The body of %s %s is no XML: %s', $this->method, $this->url, $this->body));
        }

        $items = [];
        foreach ($xml->Paths->Items->Path ?? [] as $path) {
            $items[] = (string) $path;
        }

        return [
            'callerReference' => (string) $xml->CallerReference,
            'quantity' => (int) $xml->Paths->Quantity,
            'items' => $items,
        ];
    }

    public function describe(): string
    {
        return $this->method . ' ' . $this->url;
    }
}
