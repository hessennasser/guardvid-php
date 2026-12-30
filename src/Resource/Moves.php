<?php

declare(strict_types=1);

namespace GuardVid\Resource;

use GuardVid\Client;
use GuardVid\Options;

/**
 * Moves a whole library here from another platform. A new move only reads the
 * place; nothing is moved before start(). Your students keep watching there.
 *
 * Permissions: videos.read, and videos.write to change something.
 */
final class Moves extends Resource
{
    /** What one request may carry. */
    private const LINKS_AT_ONCE = 200;
    private const BYTES_AT_ONCE = 80000;

    /**
     * Which sources are open now: links, drive, bunny, vimeo.
     *
     * @return array<array-key,mixed>
     */
    public function sources(): array
    {
        return $this->client->request('GET', '/moves/sources');
    }

    /**
     * One page of your moves, newest first: data, total, page and limit.
     *
     * @return array<array-key,mixed>
     */
    public function list(int $page = 1, int $limit = 50): array
    {
        return $this->client->request('GET', '/moves', ['query' => ['page' => $page, 'limit' => $limit]]);
    }

    /**
     * One move: status (reading, ready, moving, paused, done or failed), counts,
     * bytes, problem, and estimate: the room, the time, and the piasters a month
     * that what is left will take.
     *
     * @return array<array-key,mixed>
     */
    public function get(string $moveId): array
    {
        return $this->client->request('GET', Client::path('moves', $moveId));
    }

    /**
     * Moves the videos of a list. Each line has:
     * - url: a sharing link of Google Drive or Dropbox, or the address of the file.
     * - oldId: the id your pages know it by. A line with the same id never comes twice.
     * - title and folder (`Physics/Chapter 1`), if you like.
     *
     * A list of any length is sent in parts.
     *
     * @param array<array-key,array<string,mixed>> $links
     * @param array<string,mixed> $options name, folderId, and as for an upload: qualities, protectionProfile, contentType.
     * @return array<array-key,mixed> The move.
     */
    public function fromLinks(array $links, array $options = []): array
    {
        $parts = self::parts($links);
        if (!$parts) {
            throw new \InvalidArgumentException('Give one link or more.');
        }
        $move = $this->create('links', ['links' => array_shift($parts)], $options);
        foreach ($parts as $part) {
            $this->client->request('POST', Client::path('moves', self::id($move), 'links'), ['json' => ['links' => $part]]);
        }
        return $parts ? $this->get(self::id($move)) : $move;
    }

    /**
     * Moves a Google Drive folder with every folder inside it. Share it with
     * "Anyone with the link" first.
     *
     * @param array<string,mixed> $options As in fromLinks().
     * @return array<array-key,mixed> The move.
     */
    public function fromDrive(string $folderLink, array $options = []): array
    {
        return $this->create('drive', ['folderLink' => $folderLink], $options);
    }

    /**
     * Moves a Bunny Stream library. All three are in Bunny: Stream, your library, API.
     *
     * @param array<string,mixed> $options As in fromLinks().
     * @return array<array-key,mixed> The move.
     */
    public function fromBunny(string $libraryId, string $cdnHost, string $apiKey, array $options = []): array
    {
        return $this->create('bunny', ['libraryId' => $libraryId, 'cdnHost' => $cdnHost, 'apiKey' => $apiKey], $options);
    }

    /**
     * Moves a Vimeo account, with an access token of its owner.
     *
     * @param array<string,mixed> $options As in fromLinks().
     * @return array<array-key,mixed> The move.
     */
    public function fromVimeo(string $accessToken, array $options = []): array
    {
        return $this->create('vimeo', ['apiKey' => $accessToken], $options);
    }

    /**
     * More links for a move that was made with fromLinks().
     *
     * @param array<array-key,array<string,mixed>> $links
     * @return int How many were new.
     */
    public function addLinks(string $moveId, array $links): int
    {
        $added = 0;
        foreach (self::parts($links) as $part) {
            $answer = $this->client->request('POST', Client::path('moves', $moveId, 'links'), ['json' => ['links' => $part]]);
            $added += is_int($answer['added'] ?? null) ? $answer['added'] : 0;
        }
        return $added;
    }

    /**
     * Moves everything that is left, or with `folders` or `oldIds` a part of it:
     * one course now, the rest later.
     *
     * @param array<string,mixed> $only folders (as folders() names them), oldIds.
     * @return array<array-key,mixed> The move.
     */
    public function start(string $moveId, array $only = []): array
    {
        Options::check($only, ['folders', 'oldIds']);
        return $this->client->request('POST', Client::path('moves', $moveId, 'start'), ['json' => (object) $only]);
    }

    /**
     * Stops for now. A video already on its way still arrives.
     *
     * @return array<array-key,mixed>
     */
    public function pause(string $moveId): array
    {
        return $this->client->request('POST', Client::path('moves', $moveId, 'pause'));
    }

    /**
     * Puts the failed videos in line again.
     *
     * @return array<array-key,mixed>
     */
    public function retry(string $moveId): array
    {
        return $this->client->request('POST', Client::path('moves', $moveId, 'retry'));
    }

    /**
     * Looks for videos that are new on the other platform. Not for a list of links.
     *
     * @return array<array-key,mixed>
     */
    public function sync(string $moveId): array
    {
        return $this->client->request('POST', Client::path('moves', $moveId, 'sync'));
    }

    /**
     * @param array<string,mixed> $changes name, folderId (for what is not moved yet), apiKey (a new key of the other platform).
     * @return array<array-key,mixed>
     */
    public function update(string $moveId, array $changes): array
    {
        Options::check($changes, ['name', 'folderId', 'apiKey']);
        return $this->client->request('PATCH', Client::path('moves', $moveId), ['json' => (object) $changes]);
    }

    /** Deletes the move and its list of old ids. The videos that arrived stay. */
    public function delete(string $moveId): void
    {
        $this->client->send('DELETE', Client::path('moves', $moveId));
    }

    /**
     * The folders of the other platform, in `data`, and how far each is.
     *
     * @return array<array-key,mixed>
     */
    public function folders(string $moveId): array
    {
        return $this->client->request('GET', Client::path('moves', $moveId, 'folders'));
    }

    /**
     * Every video of a move, for foreach: oldId, videoId (null before it is
     * here), title, folder, status and problem. This is what your pages change by.
     *
     * @param array<string,mixed> $filters status, search.
     * @return \Generator<int,array<array-key,mixed>>
     */
    public function items(string $moveId, array $filters = []): \Generator
    {
        Options::check($filters, ['status', 'search']);
        return self::pages(function (int $page) use ($moveId, $filters): array {
            return $this->client->request('GET', Client::path('moves', $moveId, 'items'), ['query' => ['page' => $page] + $filters + ['limit' => 200]]);
        });
    }

    /**
     * The video that had this id on the old platform, whichever move brought it.
     * NotFoundException when no move has it.
     *
     * @return array<array-key,mixed> As in items(), with moveId.
     */
    public function find(string $oldId): array
    {
        return $this->client->request('GET', '/moves/find', ['query' => ['oldId' => $oldId]]);
    }

    /**
     * @param array<string,mixed> $place
     * @param array<string,mixed> $options
     * @return array<array-key,mixed>
     */
    private function create(string $source, array $place, array $options): array
    {
        Options::check($options, ['name', 'folderId', 'qualities', 'protectionProfile', 'contentType']);
        return $this->client->request('POST', '/moves', ['json' => ['source' => $source] + $place + $options]);
    }

    /** @param array<array-key,mixed> $move */
    private static function id(array $move): string
    {
        return is_string($move['id'] ?? null) ? $move['id'] : '';
    }

    /**
     * @param array<array-key,array<string,mixed>> $links
     * @return list<list<array<string,mixed>>>
     */
    private static function parts(array $links): array
    {
        $parts = [];
        $part = [];
        $size = 0;
        foreach ($links as $link) {
            Options::check($link, ['url', 'oldId', 'title', 'folder']);
            $own = strlen((string) json_encode($link)) + 1;
            if ($part && (count($part) >= self::LINKS_AT_ONCE || $size + $own > self::BYTES_AT_ONCE)) {
                $parts[] = $part;
                $part = [];
                $size = 0;
            }
            $part[] = $link;
            $size += $own;
        }
        if ($part) {
            $parts[] = $part;
        }
        return $parts;
    }
}
