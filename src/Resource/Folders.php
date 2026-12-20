<?php

declare(strict_types=1);

namespace GuardVid\Resource;

use GuardVid\Client;

/** Folders of videos. Permissions: folders.read and folders.write. */
final class Folders extends Resource
{
    /**
     * All folders as a tree, or only what is inside one.
     *
     * @return array<array-key,mixed>
     */
    public function tree(?string $folderId = null): array
    {
        return $this->client->request('GET', '/folders/hierarchy', ['query' => ['folder_id' => $folderId]]);
    }

    /** @return array<array-key,mixed> */
    public function get(string $folderId): array
    {
        return $this->client->request('GET', Client::path('folders', $folderId));
    }

    /**
     * Folders whose name has this text.
     *
     * @return array<array-key,mixed>
     */
    public function search(string $text): array
    {
        return $this->client->request('GET', Client::path('folders', 'search', $text));
    }

    /** @return array<array-key,mixed> */
    public function create(string $name, ?string $parentId = null, ?string $description = null): array
    {
        return $this->client->request('POST', '/folders', [
            'json' => self::fields(['name' => $name, 'parent_folder_id' => $parentId, 'description' => $description]),
        ]);
    }

    /**
     * Changes the name or the description. Null leaves it as it is.
     *
     * @return array<array-key,mixed>
     */
    public function update(string $folderId, ?string $name = null, ?string $description = null): array
    {
        return $this->client->request('PATCH', Client::path('folders', $folderId), [
            'json' => (object) self::fields(['name' => $name, 'description' => $description]),
        ]);
    }

    /**
     * Moves folders into another one.
     *
     * @param string[] $folderIds
     * @return array<array-key,mixed>
     */
    public function move(array $folderIds, string $intoFolderId): array
    {
        return $this->client->request('POST', '/folders/move', [
            'json' => ['folderIds' => array_values($folderIds), 'targetFolderId' => $intoFolderId],
        ]);
    }

    /** Deletes a folder. Its videos and folders move to the folder above it. */
    public function delete(string $folderId): void
    {
        $this->client->send('DELETE', Client::path('folders', $folderId));
    }

    /**
     * @param array<string,string|null> $fields
     * @return array<string,string>
     */
    private static function fields(array $fields): array
    {
        return array_filter($fields, static function (?string $value): bool {
            return $value !== null;
        });
    }
}
