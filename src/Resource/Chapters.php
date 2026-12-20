<?php

declare(strict_types=1);

namespace GuardVid\Resource;

use GuardVid\Client;

/** Named places on the player's bar. */
final class Chapters extends Resource
{
    /** @return array<array-key,mixed> */
    public function get(string $videoId): array
    {
        return $this->client->request('GET', Client::path('videos', $videoId, 'chapters'));
    }

    /**
     * Sets the whole list, up to 100. An empty list removes them all.
     *
     * @param array<int,array{start:int|float,title:string}> $chapters start is in seconds.
     * @return array<array-key,mixed>
     */
    public function set(string $videoId, array $chapters): array
    {
        return $this->client->request('PUT', Client::path('videos', $videoId, 'chapters'), [
            'json' => ['chapters' => array_values($chapters)],
        ]);
    }
}
