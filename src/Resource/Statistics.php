<?php

declare(strict_types=1);

namespace GuardVid\Resource;

use GuardVid\Client;
use GuardVid\Options;

/**
 * How lessons are watched, and what needs you. Permission: analytics.read, on a
 * plan with advanced analytics. On a client of Client::inSpace() it is about
 * that space only.
 */
final class Statistics extends Resource
{
    private const PART = ['folder', 'site'];

    /**
     * The totals of a period and of the days before it, day by day, when and
     * on what students watch, and how long they waited for the picture (`playing`).
     *
     * @param array<string,mixed> $filters days (the last so many, up to 366; 30 when left out), or
     *     from and to: days as YYYY-MM-DD, in Cairo time. folder (an id: a course with what is
     *     inside it) and site (the host of one website) narrow it.
     * @return array<array-key,mixed>
     */
    public function overview(array $filters = []): array
    {
        Options::check($filters, array_merge(Usage::PERIOD, self::PART));
        return $this->client->request('GET', '/statistics/overview', ['query' => $filters]);
    }

    /**
     * What needs you now, the most urgent first, each with its `kind`, its
     * `count` and the numbers of its `rule`: lessons that keep loading, videos
     * nobody watches and what they cost, students who stopped coming, and more.
     * An empty list is good news.
     *
     * @param string|null $folderId Of one course only.
     * @return list<mixed>
     */
    public function findings(?string $folderId = null): array
    {
        return array_values($this->client->request('GET', '/statistics/findings', ['query' => ['folder' => $folderId]]));
    }

    /**
     * The websites lessons were watched on in the last 62 days, the most watched first.
     *
     * @return list<mixed> Hosts, such as samir-physics.com.
     */
    public function sites(): array
    {
        return array_values($this->client->request('GET', '/statistics/sites'));
    }

    /**
     * One page of videos with their figures: data, total, page and limit.
     *
     * @param array<string,mixed> $filters As in overview(), and search (part of a title), state
     *     (watched or unwatched in the period), page, limit, sort (title, viewings, students,
     *     watched, percent, finished, bytes or last) and with it dir (asc or desc).
     * @return array<array-key,mixed>
     */
    public function lessons(array $filters = []): array
    {
        Options::check(
            $filters,
            array_merge(Usage::PERIOD, self::PART, ['search', 'state', 'sort', 'dir', 'page', 'limit'])
        );
        return $this->client->request('GET', '/statistics/lessons', ['query' => $filters]);
    }

    /**
     * Every one of them, for foreach. The next page is asked for when it is needed.
     *
     * @param array<string,mixed> $filters As in lessons(), without page.
     * @return \Generator<int,array<array-key,mixed>>
     */
    public function allLessons(array $filters = []): \Generator
    {
        return self::pages(function (int $page) use ($filters): array {
            return $this->lessons(['page' => $page] + $filters + ['limit' => 100]);
        });
    }

    /**
     * How one video is watched, in 100 equal `slices`: how many reach each,
     * what they play again and where they stop.
     *
     * @param array<string,mixed> $period days, or from and to.
     * @return array<array-key,mixed>
     */
    public function lesson(string $videoId, array $period = []): array
    {
        Options::check($period, Usage::PERIOD);
        return $this->client->request('GET', Client::path('statistics', 'lessons', $videoId), ['query' => $period]);
    }
}
