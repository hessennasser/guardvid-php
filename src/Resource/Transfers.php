<?php

declare(strict_types=1);

namespace GuardVid\Resource;

use GuardVid\Client;

/**
 * Files on their way to becoming videos. Permission: videos.write.
 *
 * status is waiting, receiving, saving, done (there is a video now) or failed
 * (then failure has a code and message says why).
 */
final class Transfers extends Resource
{
    /** @var string */
    private $path;

    /** @internal */
    public function __construct(Client $client, string $path)
    {
        parent::__construct($client);
        $this->path = $path;
    }

    /** @return array<array-key,mixed> */
    public function list(int $page = 1, int $limit = 20): array
    {
        return $this->client->request('GET', Client::path($this->path), ['query' => ['page' => $page, 'limit' => $limit]]);
    }

    /** @return array<array-key,mixed> */
    public function get(string $id): array
    {
        return $this->client->request('GET', Client::path($this->path, $id));
    }

    /** Stops it. Once it is done, delete the video instead. */
    public function cancel(string $id): void
    {
        $this->client->send('DELETE', Client::path($this->path, $id));
    }
}
