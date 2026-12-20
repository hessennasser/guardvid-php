<?php

declare(strict_types=1);

namespace GuardVid\Tests;

use GuardVid\Exception\ConnectionException;
use GuardVid\Http\Request;
use GuardVid\Http\Response;
use GuardVid\Http\Transport;

/** Answers from a list, and remembers what was asked. */
final class FakeTransport implements Transport
{
    /** @var Request[] */
    public $requests = [];

    /** @var array<int,Response|ConnectionException|callable(Request):Response> */
    private $answers;

    /** @param Response|ConnectionException|callable(Request):Response ...$answers */
    public function __construct(...$answers)
    {
        $this->answers = $answers;
    }

    public function send(Request $request): Response
    {
        $this->requests[] = $request;
        if (!$this->answers) {
            throw new \LogicException('Not expected: ' . $request->getMethod() . ' ' . $request->getUrl());
        }
        $answer = array_shift($this->answers);
        if ($answer instanceof ConnectionException) {
            throw $answer;
        }
        return $answer instanceof Response ? $answer : $answer($request);
    }

    /** @param array<array-key,mixed> $body @param array<string,string> $headers */
    public static function json(int $status, array $body = [], array $headers = []): Response
    {
        return new Response($status, $headers, (string) json_encode($body));
    }

    public function last(): Request
    {
        return $this->requests[count($this->requests) - 1];
    }
}
