<?php

declare(strict_types=1);

namespace GuardVid\Resource;

use GuardVid\Client;
use GuardVid\Options;

/**
 * Spaces: one part of your account for each teacher or website, with its own
 * videos, limits and keys. To work inside one, see Client::inSpace().
 *
 * Permissions: spaces.read, and spaces.write to change them. Only for a key of
 * the whole account: any other gets a PermissionException, code SPACE_ONLY.
 */
final class Spaces extends Resource
{
    use Keys;

    private const PLACE = 'spaces';

    /**
     * One page of spaces: data, total, page and limit.
     *
     * @param array<string,mixed> $filters search (name or your own id), status (active or stopped), page, limit.
     * @return array<array-key,mixed>
     */
    public function list(array $filters = []): array
    {
        Options::check($filters, ['search', 'status', 'page', 'limit']);
        return $this->client->request('GET', '/spaces', ['query' => $filters]);
    }

    /**
     * Every space, for foreach. The next page is asked for when it is needed.
     *
     * @param array<string,mixed> $filters As in list(), without page.
     * @return \Generator<int,array<array-key,mixed>>
     */
    public function all(array $filters = []): \Generator
    {
        return self::pages(function (int $page) use ($filters): array {
            return $this->list(['page' => $page] + $filters + ['limit' => 50]);
        });
    }

    /**
     * One space: id, name, externalId, folderId, sites, status, videos,
     * storedBytes, limits.
     *
     * @return array<array-key,mixed>
     */
    public function get(string $spaceId): array
    {
        return $this->client->request('GET', Client::path('spaces', $spaceId));
    }

    /**
     * Makes a space. With externalId it is safe to call at every sign-up: when
     * there is a space with that id you get it as it is, with `created` false.
     *
     * Options:
     * - externalId: your own id for the teacher or website.
     * - sites: the websites its videos play on. Every site of your account when left out.
     * - limits: as in setLimits().
     *
     * @param array<string,mixed> $options
     * @return array<array-key,mixed> The space, with `created`.
     */
    public function create(string $name, array $options = []): array
    {
        Options::check($options, ['externalId', 'sites', 'limits']);
        return $this->client->request('POST', '/spaces', [
            'json' => ['name' => $name] + self::fields(Options::only($options, ['externalId', 'sites', 'limits'])),
        ]);
    }

    /**
     * Changes what you give. With status `stopped` everything stays, but nothing
     * plays or uploads and its keys are refused; `active` starts it again.
     *
     * @param array<string,mixed> $changes name, externalId, status, and sites and limits, which are whole new lists.
     * @return array<array-key,mixed>
     */
    public function update(string $spaceId, array $changes): array
    {
        Options::check($changes, ['name', 'externalId', 'status', 'sites', 'limits']);
        return $this->client->request('PATCH', Client::path('spaces', $spaceId), ['json' => (object) self::fields($changes)]);
    }

    /** Deletes a space that was never used. Stop one that was, with update() (ConflictException). */
    public function delete(string $spaceId): void
    {
        $this->client->send('DELETE', Client::path('spaces', $spaceId));
    }

    /**
     * Every limit, with what is used of it: `account` for the whole account, and
     * `spaces`, each with its spaceId.
     *
     * @return array<array-key,mixed>
     */
    public function limits(): array
    {
        return $this->client->request('GET', '/spaces/limits');
    }

    /**
     * Sets all limits of a space. What is not in the list has no limit any more.
     *
     * Each limit has:
     * - metric: storage (bytes kept now), watched (bytes this month) or money
     *   (piasters this month, on pay as you go).
     * - amount.
     * - atLimit: warn (you are only told; the default), uploads (new uploads
     *   stop) or all (uploads and playback stop).
     *
     * @param array<array-key,array<string,mixed>> $limits
     * @return array<array-key,mixed> The limits now, with what is used of each.
     */
    public function setLimits(string $spaceId, array $limits): array
    {
        return $this->client->request('PUT', Client::path('spaces', $spaceId, 'limits'), ['json' => self::fields(['limits' => $limits])]);
    }

    /**
     * What each space used in a period, side by side, in the field `data`. The
     * row with id null is what is in no space.
     *
     * @param array<string,mixed> $period As in Usage::account().
     * @return array<array-key,mixed>
     */
    public function usage(array $period = []): array
    {
        Options::check($period, Usage::PERIOD);
        return $this->client->request('GET', '/spaces/usage', ['query' => $period]);
    }

    /**
     * GuardVid refuses the figures that its own answers have in a limit, so they
     * are left out: a list can be read, changed and sent back.
     *
     * @param array<string,mixed> $fields
     * @return array<string,mixed>
     */
    private static function fields(array $fields): array
    {
        if (!isset($fields['limits']) || !is_array($fields['limits'])) {
            return $fields;
        }
        $limits = [];
        foreach ($fields['limits'] as $limit) {
            if (!is_array($limit)) {
                throw new \InvalidArgumentException('limits is a list of limits, each with metric, amount and atLimit.');
            }
            Options::check($limit, ['metric', 'amount', 'atLimit', 'used', 'percent', 'spaceId']);
            $limits[] = Options::only($limit, ['metric', 'amount', 'atLimit']);
        }
        return ['limits' => $limits] + $fields;
    }
}
