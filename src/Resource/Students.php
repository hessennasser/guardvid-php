<?php

declare(strict_types=1);

namespace GuardVid\Resource;

use GuardVid\Client;
use GuardVid\Options;

/**
 * What students watched. Permission: students.read. New figures take about half
 * a minute to appear.
 */
final class Students extends Resource
{
    /**
     * One page of students: data, total, page and limit.
     *
     * @param array<string,mixed> $filters search (name, email or id), page, limit.
     * @return array<array-key,mixed>
     */
    public function list(array $filters = []): array
    {
        Options::check($filters, ['search', 'page', 'limit']);
        return $this->client->request('GET', '/students', ['query' => $filters]);
    }

    /**
     * Every student, for foreach.
     *
     * @return \Generator<int,array<array-key,mixed>>
     */
    public function all(string $search = ''): \Generator
    {
        return self::pages(function (int $page) use ($search): array {
            return $this->list(['page' => $page, 'limit' => 50] + ($search !== '' ? ['search' => $search] : []));
        });
    }

    /**
     * How far one student is, in a folder or in a list of videos.
     *
     * @param array<string,mixed> $about viewerId or viewerEmail, and folderId or videoIds (a list).
     * @return array<array-key,mixed> percent, completed, lessons, and each video in videos.
     */
    public function progress(array $about): array
    {
        Options::check($about, ['viewerId', 'viewerEmail', 'folderId', 'videoIds']);
        return $this->client->request('GET', '/students/progress', ['query' => $about]);
    }

    /**
     * Who watched one video.
     *
     * @return array<array-key,mixed>
     */
    public function ofVideo(string $videoId, int $page = 1, int $limit = 20): array
    {
        return $this->client->request('GET', Client::path('videos', $videoId, 'students'), [
            'query' => ['page' => $page, 'limit' => $limit],
        ]);
    }
}
