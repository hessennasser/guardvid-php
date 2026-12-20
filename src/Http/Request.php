<?php

declare(strict_types=1);

namespace GuardVid\Http;

use GuardVid\Secret;

/** One request to GuardVid, ready to send. */
final class Request
{
    /** @var string */
    private $method;

    /** @var string */
    private $url;

    /** @var array<string,string> */
    private $headers;

    /** @var string|null */
    private $body;

    /** @var float */
    private $timeout;

    /** @var float */
    private $connectTimeout;

    /** @var Secret */
    private $key;

    /** @param array<string,string> $headers Without the API key. */
    public function __construct(
        string $method,
        string $url,
        array $headers,
        ?string $body,
        float $timeout,
        float $connectTimeout,
        Secret $key
    ) {
        $this->method = $method;
        $this->url = $url;
        $this->headers = $headers;
        $this->body = $body;
        $this->timeout = $timeout;
        $this->connectTimeout = $connectTimeout;
        $this->key = $key;
    }

    public function getMethod(): string
    {
        return $this->method;
    }

    public function getUrl(): string
    {
        return $this->url;
    }

    /**
     * All headers, with the API key. Never log them.
     *
     * @return array<string,string>
     */
    public function getHeaders(): array
    {
        return ['X-API-Key' => $this->key->reveal()] + $this->headers;
    }

    public function getBody(): ?string
    {
        return $this->body;
    }

    /** Seconds for the whole request. */
    public function getTimeout(): float
    {
        return $this->timeout;
    }

    /** Seconds to reach the server. */
    public function getConnectTimeout(): float
    {
        return $this->connectTimeout;
    }

    /** @return array<string,mixed> */
    public function __debugInfo(): array
    {
        return ['method' => $this->method, 'bodyBytes' => strlen((string) $this->body)];
    }
}
