<?php

declare(strict_types=1);

namespace GuardVid\Resource;

use GuardVid\Client;
use GuardVid\Exception\ProcessingFailedException;
use GuardVid\Exception\WaitTimeoutException;
use GuardVid\Http\Multipart;
use GuardVid\Options;

/** Your videos. Permissions: videos.read, and videos.write to change them. */
final class Videos extends Resource
{
    /** upload() holds the whole file in memory, so larger ones go in parts. */
    public const LARGEST_SMALL_FILE = 64 * 1024 * 1024;

    private const TYPES = [
        'mp4' => 'video/mp4',
        'm4v' => 'video/mp4',
        'webm' => 'video/webm',
        'mov' => 'video/quicktime',
    ];
    private const DETAILS = ['title', 'description', 'folderId', 'tags', 'protectionProfile'];
    /** Fixed at upload, because the files are made then. */
    private const NEW_DETAILS = ['title', 'description', 'folderId', 'tags', 'protectionProfile', 'contentType', 'qualities'];

    /**
     * One page of videos, newest first: data and pagination.
     *
     * @param array<string,mixed> $filters page, limit, search, folderId, status, tags, sortBy, sortOrder.
     * @return array<array-key,mixed>
     */
    public function list(array $filters = []): array
    {
        Options::check($filters, ['page', 'limit', 'search', 'folderId', 'status', 'tags', 'sortBy', 'sortOrder']);
        return $this->client->request('GET', '/videos', ['query' => $filters]);
    }

    /**
     * Every video, for foreach. The next page is asked for when it is needed.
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

    /** @return array<array-key,mixed> */
    public function get(string $videoId): array
    {
        return $this->client->request('GET', Client::path('videos', $videoId));
    }

    /**
     * @param array<string,mixed> $changes title, description, tags, folderId, protectionProfile.
     * @return array<array-key,mixed>
     */
    public function update(string $videoId, array $changes): array
    {
        Options::check($changes, self::DETAILS);
        return $this->client->request('PATCH', Client::path('videos', $videoId), ['json' => (object) $changes]);
    }

    /** Deletes the video and its files for good. */
    public function delete(string $videoId): void
    {
        $this->client->send('DELETE', Client::path('videos', $videoId));
    }

    /**
     * Uploads a file of up to 64 MB in one request. Use uploadLarge() for more.
     *
     * Details: title (the file's name when left out), description, folderId,
     * tags, protectionProfile (traced or plain), type, idempotencyKey, and
     * - contentType: what the lesson shows: mixed, screen or camera.
     * - qualities: the ones to make, such as [720, 480], of 1080, 720, 480, 360, and 240 without tracing.
     * What you leave out of the two is as the folder says, or else mixed and
     * every quality that fits the file. Both are fixed at upload.
     *
     * @param array<string,mixed> $details
     * @return array<array-key,mixed> The video, still being prepared. See wait().
     */
    public function upload(string $path, array $details = []): array
    {
        Options::check($details, array_merge(self::NEW_DETAILS, ['type', 'idempotencyKey']));
        $type = Options::text($details, 'type', self::TYPES[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? '');
        if ($type === '') {
            throw new \InvalidArgumentException('Give the type of the file: video/mp4, video/webm or video/quicktime.');
        }
        $form = new Multipart();
        $fields = Options::only($details, self::NEW_DETAILS) + ['title' => pathinfo($path, PATHINFO_FILENAME)];
        if (isset($fields['qualities']) && is_array($fields['qualities'])) {
            $fields['qualities'] = implode(',', array_filter($fields['qualities'], 'is_scalar'));
        }
        foreach ($fields as $name => $value) {
            $form->field($name, $value);
        }
        $form->file('video', basename($path), $type, self::read($path, self::LARGEST_SMALL_FILE, 'Use uploadLarge().'));
        return $this->client->request('POST', '/videos', ['form' => $form] + Options::only($details, ['idempotencyKey']));
    }

    /**
     * Uploads a file of any size in parts. A part that breaks is sent again
     * from where it stopped.
     *
     * Details: title, description, folderId, tags, protectionProfile,
     * contentType and qualities as in upload(), and
     * - onProgress: function (int $sent, int $total).
     * - onStart: function (string $uploadId). Save the id to go on after a crash.
     * - resume: the id of an upload that stopped, to go on with the same file.
     * - chunkSize: bytes in one part (8 MB).
     *
     * @param array<string,mixed> $details
     * @return array<array-key,mixed> The upload: its videoId is the id of the video. See wait().
     */
    public function uploadLarge(string $path, array $details = []): array
    {
        return (new PartsUpload($this->client))->send($path, $details);
    }

    /**
     * Makes a video from a link: Google Drive, Dropbox or a file's own address.
     * Share the file with "anyone with the link" first. An address with a port
     * other than 80 and 443 is refused.
     *
     * @param array<string,mixed> $details title, description, folderId, tags, protectionProfile,
     *     contentType and qualities as in upload(), idempotencyKey.
     * @return array<array-key,mixed> The import: its videoId is the id the video will have. See wait().
     */
    public function import(string $url, array $details = []): array
    {
        Options::check($details, array_merge(self::NEW_DETAILS, ['idempotencyKey']));
        return $this->client->request('POST', '/imports', [
            'json' => ['url' => $url] + Options::only($details, self::NEW_DETAILS),
        ] + Options::only($details, ['idempotencyKey']));
    }

    /**
     * Waits until students can watch, and returns the video. For scripts and
     * background jobs; a website should use the webhook video.ready instead.
     *
     * @param string|array<array-key,mixed> $video A video id, or the answer of upload(), uploadLarge() or import().
     * @param array<string,mixed> $options timeout (seconds, 3600), interval (seconds, 5), onStatus: function (string $status).
     * @return array<array-key,mixed>
     * @throws ProcessingFailedException When the file could not become a video.
     * @throws WaitTimeoutException
     */
    public function wait($video, array $options = []): array
    {
        Options::check($options, ['timeout', 'interval', 'onStatus']);
        $timeout = Options::number($options, 'timeout', 3600, 0);
        $interval = Options::number($options, 'interval', 5, 0.1);
        $onStatus = $options['onStatus'] ?? null;

        $id = is_array($video) ? Options::text($video, 'videoId', Options::text($video, 'id')) : $video;
        // An upload or an import is not a video before it is done.
        $path = '';
        if (is_array($video) && isset($video['kind'])) {
            $path = Client::path($video['kind'] === 'link' ? 'imports' : 'uploads', Options::text($video, 'id'));
        }

        $start = microtime(true);
        $slept = 0.0;
        $shown = '';
        for (;;) {
            $now = $path !== '' ? $this->client->request('GET', $path) : $this->get($id);
            $status = Options::text($now, 'status');
            if ($status !== $shown && is_callable($onStatus)) {
                $onStatus($status);
            }
            $shown = $status;
            if ($status === 'failed') {
                throw new ProcessingFailedException(
                    Options::text($now, 'message', 'GuardVid could not make a video of this file.'),
                    Options::text($now, 'failure')
                );
            }
            if ($path !== '' && $status === 'done') {
                $path = '';
                continue;
            }
            if ($path === '' && $status === 'ready') {
                return $now;
            }
            if (max($slept, microtime(true) - $start) + $interval > $timeout) {
                throw new WaitTimeoutException('The video ' . $id . ' is not ready yet. Its status is ' . $status . '.');
            }
            $this->client->sleep($interval);
            $slept += $interval;
        }
    }
}
