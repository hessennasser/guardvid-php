<?php

declare(strict_types=1);

namespace GuardVid\Resource;

use GuardVid\Client;
use GuardVid\Options;

/**
 * Folders of videos. Permissions: folders.read and folders.write, with
 * videos.write too for updateSettings(), and folders.keys for the keys.
 */
final class Folders extends Resource
{
    use Keys;

    private const PLACE = 'folders';
    private const SETTINGS = [
        'allowedDomains', 'passMinutes', 'downloadGuard', 'sharedPassNetworks', 'sharedPassWindowMinutes',
        'sharedPassAction', 'watchWhere', 'playbackSpeeds', 'deviceLimit', 'uploadQualities', 'uploadProtection', 'uploadContentType',
    ];

    /**
     * All folders as a tree, or only what is inside one.
     *
     * @param bool $videos False leaves the videos out: much quicker for a large library.
     * @return array<array-key,mixed>
     */
    public function tree(?string $folderId = null, bool $videos = true): array
    {
        return $this->client->request('GET', '/folders/hierarchy', [
            'query' => ['folder_id' => $folderId, 'videos' => $videos ? null : 'none'],
        ]);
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

    /** Deletes the folder WITH every folder and video in it, for good. */
    public function delete(string $folderId): void
    {
        $this->client->send('DELETE', Client::path('folders', $folderId));
    }

    /**
     * What a folder sets for its videos: `settings` (null where it sets
     * nothing), `effective` (what is in force) and `inherited` (what would be
     * if this folder set nothing). Not for your home folder: it follows the account.
     *
     * @return array<array-key,mixed>
     */
    public function settings(string $folderId): array
    {
        return $this->client->request('GET', Client::path('folders', $folderId, 'settings'));
    }

    /**
     * Changes only what you give. Null takes a setting away, so the folder above
     * it, and in the end the account, decides again.
     *
     * For every video in it, unless the video says otherwise: allowedDomains,
     * passMinutes, downloadGuard (off, alert, block, end or pause),
     * sharedPassNetworks, sharedPassWindowMinutes, sharedPassAction (alert,
     * block_network or revoke), watchWhere (anywhere, app_first, app_only or
     * web_only), playbackSpeeds (such as [1, 1.25, 1.5]) and deviceLimit.
     *
     * For new videos, when the upload does not say: uploadQualities (such as
     * [720, 480]), uploadProtection (traced or plain) and uploadContentType
     * (mixed, screen or camera).
     *
     * @param array<string,mixed> $changes
     * @return array<array-key,mixed> As in settings().
     */
    public function updateSettings(string $folderId, array $changes): array
    {
        Options::check($changes, self::SETTINGS);
        return $this->client->request('PATCH', Client::path('folders', $folderId, 'settings'), ['json' => (object) $changes]);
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
