<?php

declare(strict_types=1);

namespace GuardVid\Resource;

use GuardVid\Client;

/**
 * Keys that reach one space or one folder and nothing else.
 *
 * @internal Use Spaces and Folders.
 */
trait Keys
{
    /**
     * The keys that reach only this one, newest first: id, name, hint, scopes,
     * active, expiresAt and more. The key itself is never listed.
     *
     * @return array<array-key,mixed>
     */
    public function keys(string $id): array
    {
        return $this->client->request('GET', Client::path(self::PLACE, $id, 'keys'));
    }

    /**
     * Makes a key that reaches only this one, up to 5 for each. Save `key`
     * from the answer now: it is shown only once.
     *
     * @param string[] $scopes Permissions such as videos.read, never more than your own key has.
     * @param string|null $expiresAt When it stops working, ISO 8601. One year when left out.
     * @return array<array-key,mixed>
     */
    public function createKey(string $id, string $name, array $scopes, ?string $expiresAt = null): array
    {
        return $this->client->request('POST', Client::path(self::PLACE, $id, 'keys'), [
            'json' => ['name' => $name, 'scopes' => array_values($scopes)]
                + ($expiresAt !== null ? ['expiresAt' => $expiresAt] : []),
        ]);
    }

    /** Deletes a key for good. It stops at once. */
    public function deleteKey(string $id, int $keyId): void
    {
        $this->client->send('DELETE', Client::path(self::PLACE, $id, 'keys', (string) $keyId));
    }
}
