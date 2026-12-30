<?php

declare(strict_types=1);

namespace GuardVid;

use GuardVid\Exception\ApiException;
use GuardVid\Exception\ConnectionException;
use GuardVid\Http\CurlTransport;
use GuardVid\Http\Multipart;
use GuardVid\Http\Request;
use GuardVid\Http\Response;
use GuardVid\Http\Transport;
use GuardVid\Resource\Chapters;
use GuardVid\Resource\Devices;
use GuardVid\Resource\Folders;
use GuardVid\Resource\LiveLessons;
use GuardVid\Resource\Moves;
use GuardVid\Resource\Passes;
use GuardVid\Resource\Poster;
use GuardVid\Resource\Spaces;
use GuardVid\Resource\Statistics;
use GuardVid\Resource\Students;
use GuardVid\Resource\Subtitles;
use GuardVid\Resource\Transfers;
use GuardVid\Resource\Usage;
use GuardVid\Resource\Videos;
use GuardVid\Resource\Webhooks;

/**
 * The GuardVid API, for your server. Never use it where a visitor can read the
 * API key.
 *
 * Answers are arrays, as the API sends them.
 */
class Client
{
    public const VERSION = '1.1.0';
    public const BASE_URL = 'https://api.guardvid.com/v1';

    /** This computer: nobody is on the way to read the key. */
    private const LOOPBACK = ['localhost', '127.0.0.1', '[::1]'];

    private const OPTIONS = [
        'base_url', 'timeout', 'connect_timeout', 'upload_timeout', 'retries', 'max_retry_wait', 'transport', 'sleep',
    ];

    /** @var Secret */
    private $key;

    /** @var string */
    private $baseUrl;

    /** @var float */
    private $timeout;

    /** @var float */
    private $connectTimeout;

    /** @var float */
    private $uploadTimeout;

    /** @var int */
    private $retries;

    /** @var float */
    private $maxRetryWait;

    /** @var Transport */
    private $transport;

    /** @var callable(float):void */
    private $sleep;

    /** @var string Empty for the whole account. */
    private $space = '';

    /**
     * Options:
     * - base_url: another address of the API. It starts with https://, except on this computer.
     * - timeout: seconds for one request (30).
     * - connect_timeout: seconds to reach the server (10).
     * - upload_timeout: seconds for a request that sends a file or a part of one (600).
     * - retries: more tries after a lost connection, 429 or 5xx (3).
     * - max_retry_wait: never wait longer than this many seconds for a try (30).
     * - transport: your own way to send requests.
     * - sleep: called with seconds instead of PHP's own sleep.
     *
     * @param array<string,mixed> $options
     */
    public function __construct(
        #[\SensitiveParameter]
        string $apiKey,
        array $options = []
    ) {
        Options::check($options, self::OPTIONS);
        $apiKey = trim($apiKey);
        // Anything else would break the header it is sent in.
        if (preg_match('/^[\x21-\x7e]+$/', $apiKey) !== 1) {
            throw new \InvalidArgumentException('The GuardVid API key is empty or has characters that a key cannot have.');
        }
        $this->key = new Secret($apiKey);
        $this->baseUrl = rtrim(Options::text($options, 'base_url', self::BASE_URL), '/');
        self::checkAddress($this->baseUrl);
        $this->timeout = Options::number($options, 'timeout', 30, 0.001);
        $this->connectTimeout = Options::number($options, 'connect_timeout', 10, 0.001);
        $this->uploadTimeout = Options::number($options, 'upload_timeout', 600, 0.001);
        $this->retries = (int) Options::number($options, 'retries', 3, 0);
        $this->maxRetryWait = Options::number($options, 'max_retry_wait', 30, 0);

        $transport = $options['transport'] ?? null;
        if ($transport !== null && !$transport instanceof Transport) {
            throw new \InvalidArgumentException('transport must implement ' . Transport::class);
        }
        $this->transport = $transport ?? new CurlTransport();

        $sleep = $options['sleep'] ?? null;
        if ($sleep !== null && !is_callable($sleep)) {
            throw new \InvalidArgumentException('sleep must be callable');
        }
        $this->sleep = $sleep ?? static function (float $seconds): void {
            usleep((int) ($seconds * 1000000));
        };
    }

    private static function checkAddress(string $url): void
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (preg_match('/\s/', $url) === 1 || !in_array($scheme, ['https', 'http'], true) || $host === '') {
            throw new \InvalidArgumentException('base_url must be an address like ' . self::BASE_URL);
        }
        if (isset($parts['user']) || strpbrk($url, '?#') !== false) {
            throw new \InvalidArgumentException('base_url must be only an address, with no name, ? or #.');
        }
        if ($scheme === 'http' && !in_array($host, self::LOOPBACK, true)) {
            throw new \InvalidArgumentException('base_url must start with https://, or anyone on the way can read the key.');
        }
    }

    /**
     * A copy of this client that works in one space only: what it lists is in
     * that space, what it makes goes there, and anything else is not found
     * (NotFoundException). For a key of the whole account.
     *
     * @param string $space The id of the space, or your own externalId for it.
     */
    public function inSpace(string $space): self
    {
        // GuardVid takes an empty one for the whole account.
        if (preg_match('/^[\x21-\x7e]+$/D', $space) !== 1) {
            throw new \InvalidArgumentException('The id of the space is empty or has characters that it cannot have.');
        }
        $copy = clone $this;
        $copy->space = $space;
        return $copy;
    }

    /** Viewing passes: one for each student who opens a lesson. */
    public function passes(): Passes
    {
        return new Passes($this);
    }

    /** Your videos: list, change, upload. */
    public function videos(): Videos
    {
        return new Videos($this);
    }

    /**
     * Live lessons: make one, give students passes, end it. Only for accounts
     * whose plan has live lessons.
     */
    public function liveLessons(): LiveLessons
    {
        return new LiveLessons($this);
    }

    /** Uploads in parts that are not videos yet. */
    public function uploads(): Transfers
    {
        return new Transfers($this, 'uploads');
    }

    /** Uploads from a link that are not videos yet. */
    public function imports(): Transfers
    {
        return new Transfers($this, 'imports');
    }

    public function subtitles(): Subtitles
    {
        return new Subtitles($this);
    }

    public function chapters(): Chapters
    {
        return new Chapters($this);
    }

    /** The picture shown before a video plays. */
    public function poster(): Poster
    {
        return new Poster($this);
    }

    public function folders(): Folders
    {
        return new Folders($this);
    }

    /** One part of the account for each teacher or website. See inSpace() for working in one. */
    public function spaces(): Spaces
    {
        return new Spaces($this);
    }

    /** A whole library that moves here from another platform. */
    public function moves(): Moves
    {
        return new Moves($this);
    }

    /** How lessons are watched, and what needs you. */
    public function statistics(): Statistics
    {
        return new Statistics($this);
    }

    /** What was stored and streamed, and what it cost. */
    public function usage(): Usage
    {
        return new Usage($this);
    }

    /** What students watched. */
    public function students(): Students
    {
        return new Students($this);
    }

    /** The devices students watch on. */
    public function devices(): Devices
    {
        return new Devices($this);
    }

    /** The addresses of yours that GuardVid sends events to. See Webhook for receiving them. */
    public function webhooks(): Webhooks
    {
        return new Webhooks($this);
    }

    /**
     * Calls any route, also one this library has no method for, and returns the
     * decoded answer (an empty array when there is no body).
     *
     * Options: query, json, form (a Multipart), headers, idempotencyKey
     * (your own, or false for none).
     *
     * @param array<string,mixed> $options
     * @return array<array-key,mixed>
     */
    public function request(string $method, string $path, array $options = []): array
    {
        $response = $this->send($method, $path, $options);
        if ($response->getStatus() === 204 || trim($response->getBody()) === '') {
            return [];
        }
        $answer = json_decode($response->getBody(), true);
        if (!is_array($answer)) {
            throw ApiException::of(
                'GuardVid sent an answer that is not JSON. Check base_url.',
                $response->getStatus(),
                'UNEXPECTED_ANSWER'
            );
        }
        return $answer;
    }

    /**
     * Like request(), for answers that are not JSON. Throws for an error answer.
     *
     * More options: body (bytes as they are) and once (do not try again).
     *
     * @internal
     * @param array<string,mixed> $options
     */
    public function send(string $method, string $path, array $options = []): Response
    {
        Options::check($options, ['query', 'json', 'form', 'body', 'headers', 'idempotencyKey', 'once']);
        $request = $this->build(strtoupper($method), $path, $options);
        // A POST without an Idempotency-Key could do its work twice.
        $safe = $request->getMethod() !== 'POST' || isset($request->getHeaders()['Idempotency-Key']);
        $tries = empty($options['once']) && $safe ? $this->retries : 0;

        for ($try = 0; ; $try++) {
            try {
                $response = $this->transport->send($request);
                if ($response->getStatus() >= 200 && $response->getStatus() < 300) {
                    return $response;
                }
                $problem = $this->problem($response);
                // IDEMPOTENCY_LIMIT lasts until tomorrow, so waiting a moment does not help.
                $again = ($problem->getStatus() === 429 && $problem->getErrorCode() !== 'IDEMPOTENCY_LIMIT')
                    || $problem->getStatus() >= 500
                    // Our own first try, still running after its connection was lost.
                    || ($try > 0 && $problem->getErrorCode() === 'IDEMPOTENCY_IN_PROGRESS');
                $wait = $problem->getRetryAfter();
                $busy = self::busy($problem);
            } catch (ConnectionException $exception) {
                $problem = new ConnectionException($this->withoutKey($exception->getMessage()));
                $again = true;
                $wait = null;
                $busy = false;
            }
            if (!$again || $try >= $tries || !$this->pause($try, $wait, $busy)) {
                throw $problem;
            }
        }
    }

    /**
     * Waits before the next try: as long as GuardVid asked, or 0.5, 1, 2…
     * seconds, twice that when it is busy. Answers false when that is longer than max_retry_wait.
     *
     * @internal
     */
    public function pause(int $try, ?int $asked = null, bool $busy = false): bool
    {
        if ($asked !== null && $asked > $this->maxRetryWait) {
            return false;
        }
        // Not all at the same moment, when many servers lost the connection together.
        $own = ($busy ? 1 : 0.5) * (2 ** min($try, 10)) * (1 + random_int(0, 250) / 1000);
        $own = min($this->maxRetryWait, $own);
        $this->sleep($asked !== null ? (float) max($asked, 0) : $own);
        return true;
    }

    /**
     * Whether there were too many requests. The server in front of the API says
     * that with 503 and a web page, without Retry-After.
     *
     * @internal
     */
    public static function busy(ApiException $problem): bool
    {
        return in_array($problem->getStatus(), [429, 503], true);
    }

    /** @internal */
    public function sleep(float $seconds): void
    {
        ($this->sleep)($seconds);
    }

    /**
     * Makes a path of its parts, each one escaped.
     *
     * @internal
     */
    public static function path(string ...$parts): string
    {
        $path = '';
        foreach ($parts as $part) {
            // An empty id would ask for the whole list, or delete somewhere else.
            if (trim($part) === '' || $part === '.' || $part === '..') {
                throw new \InvalidArgumentException('An id is empty or not valid.');
            }
            $path .= '/' . rawurlencode($part);
        }
        return $path;
    }

    /** @return array<string,mixed> */
    public function __debugInfo(): array
    {
        return ['baseUrl' => $this->baseUrl, 'key' => '[hidden]'];
    }

    /** @param array<string,mixed> $options */
    private function build(string $method, string $path, array $options): Request
    {
        $url = $this->baseUrl . $path;
        $query = self::query((array) ($options['query'] ?? []));
        if ($query !== '') {
            $url .= '?' . $query;
        }

        $headers = ['Accept' => 'application/json', 'User-Agent' => 'guardvid-php/' . self::VERSION];
        if ($this->space !== '') {
            $headers['X-Space-Id'] = $this->space;
        }
        $body = null;
        $timeout = $this->timeout;
        $form = $options['form'] ?? null;
        if ($form instanceof Multipart) {
            $headers['Content-Type'] = $form->getContentType();
            $body = $form->getBody();
            $timeout = $this->uploadTimeout;
        } elseif (array_key_exists('json', $options)) {
            $headers['Content-Type'] = 'application/json';
            $body = json_encode($options['json'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
            if ($body === false) {
                throw new \InvalidArgumentException('The request cannot be sent as JSON: ' . json_last_error_msg());
            }
        } elseif (isset($options['body']) && is_string($options['body'])) {
            $body = $options['body'];
            $timeout = $this->uploadTimeout;
        }
        $given = $options['headers'] ?? [];
        foreach (is_array($given) ? $given : [] as $name => $value) {
            $headers[(string) $name] = is_scalar($value) ? (string) $value : '';
        }
        // With it GuardVid answers a repeat with the first result, so a second
        // try after a lost answer does not make a second pass or video.
        if ($method === 'POST' && !isset($headers['Tus-Resumable']) && ($options['idempotencyKey'] ?? null) !== false) {
            $headers['Idempotency-Key'] = Options::text($options, 'idempotencyKey', bin2hex(random_bytes(16)));
        }
        if (preg_match('/[\r\n]/', implode('', $headers)) === 1) {
            throw new \InvalidArgumentException('A header cannot have a line break.');
        }
        return new Request($method, $url, $headers, $body, $timeout, $this->connectTimeout, $this->key);
    }

    /** @param array<array-key,mixed> $query */
    private static function query(array $query): string
    {
        $fields = [];
        foreach ($query as $name => $value) {
            if ($value === null) {
                continue;
            }
            if (is_bool($value)) {
                $value = $value ? 'true' : 'false';
            }
            $fields[$name] = is_array($value) ? implode(',', array_filter($value, 'is_scalar')) : $value;
        }
        return http_build_query($fields, '', '&', PHP_QUERY_RFC3986);
    }

    private function problem(Response $response): ApiException
    {
        $status = $response->getStatus();
        $answer = json_decode($response->getBody(), true);
        $answer = is_array($answer) ? $answer : [];

        $errors = [];
        foreach ([$answer['errors'] ?? null, $answer['message'] ?? null] as $list) {
            if (!$errors && is_array($list)) {
                $errors = array_values(array_filter($list, 'is_string'));
            }
        }
        $message = $answer['message'] ?? null;
        if (!is_string($message) || $message === '') {
            $message = $errors ? implode(' ', $errors) : 'GuardVid answered with error ' . $status . '.';
            if (!$errors && $status === 503) {
                $message = 'GuardVid is busy or got too many requests at once (error 503). Try again in a moment.';
            }
        }
        if ($status >= 300 && $status < 400) {
            $message = 'GuardVid answered with a redirect, which is not followed because it would carry your API key. Check base_url.';
        }
        $code = $answer['code'] ?? null;
        $correlation = $answer['correlationId'] ?? $response->getHeader('X-Correlation-Id');

        return ApiException::of(
            $this->withoutKey($message),
            $status,
            is_string($code) ? $code : '',
            is_string($correlation) ? $correlation : null,
            self::seconds($response->getHeader('Retry-After')),
            array_map([$this, 'withoutKey'], $errors)
        );
    }

    /** Retry-After is a number of seconds or a date. */
    private static function seconds(?string $header): ?int
    {
        if ($header === null || $header === '') {
            return null;
        }
        if (ctype_digit($header)) {
            return (int) $header;
        }
        $at = strtotime($header);
        return $at === false ? null : max(0, $at - time());
    }

    private function withoutKey(string $text): string
    {
        return str_replace($this->key->reveal(), '[hidden]', $text);
    }
}
