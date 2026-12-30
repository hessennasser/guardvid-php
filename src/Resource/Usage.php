<?php

declare(strict_types=1);

namespace GuardVid\Resource;

use GuardVid\Client;
use GuardVid\Options;

/**
 * What was stored and streamed, and what it cost. Permission: analytics.read.
 * On a client of Client::inSpace() it is about that space only.
 *
 * `money` is in piasters (100 are 1 EGP). It is null on a plan, and for a key
 * without the permission spaces.read.
 */
final class Usage extends Resource
{
    /** @internal */
    public const PERIOD = ['days', 'from', 'to'];

    /**
     * The whole account in a period: storedBytes, videos, deliveredBytes,
     * deliveredBefore (the period before), money, and lists by day, kind and site.
     *
     * @param array<string,mixed> $period days (the last so many, up to 366; 30 when
     *     left out), or from and to: days as YYYY-MM-DD, in Cairo time.
     * @return array<array-key,mixed>
     */
    public function account(array $period = []): array
    {
        Options::check($period, self::PERIOD);
        return $this->client->request('GET', '/usage', ['query' => $period]);
    }

    /**
     * One page of videos and live lessons with what each used: data, total,
     * page and limit. Deleted ones too, when they were used in the period.
     *
     * @param array<string,mixed> $filters days, from, to, search (part of a title), page, limit,
     *     sort (title, stored, delivered, watched or cost) and with it dir (asc or desc).
     * @return array<array-key,mixed>
     */
    public function items(array $filters = []): array
    {
        Options::check($filters, array_merge(self::PERIOD, ['search', 'sort', 'dir', 'page', 'limit']));
        return $this->client->request('GET', '/usage/items', ['query' => $filters]);
    }

    /**
     * Every one of them, for foreach. The next page is asked for when it is needed.
     *
     * @param array<string,mixed> $filters As in items(), without page.
     * @return \Generator<int,array<array-key,mixed>>
     */
    public function allItems(array $filters = []): \Generator
    {
        return self::pages(function (int $page) use ($filters): array {
            return $this->items(['page' => $page] + $filters + ['limit' => 100]);
        });
    }

    /**
     * Everything one video or live lesson used: in the `period`, in the period
     * `before`, and `ever`. Also for a deleted one.
     *
     * @param array<string,mixed> $period As in account().
     * @return array<array-key,mixed>
     */
    public function item(string $id, array $period = []): array
    {
        Options::check($period, self::PERIOD);
        return $this->client->request('GET', Client::path('usage', 'items', $id), ['query' => $period]);
    }
}
