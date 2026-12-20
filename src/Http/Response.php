<?php

declare(strict_types=1);

namespace GuardVid\Http;

/** An answer of the server. */
final class Response
{
    /** @var int */
    private $status;

    /** @var array<string,string> */
    private $headers = [];

    /** @var string */
    private $body;

    /** @param array<string,string> $headers */
    public function __construct(int $status, array $headers = [], string $body = '')
    {
        $this->status = $status;
        foreach ($headers as $name => $value) {
            $this->headers[strtolower((string) $name)] = $value;
        }
        $this->body = $body;
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    public function getHeader(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    public function getBody(): string
    {
        return $this->body;
    }
}
