<?php

declare(strict_types=1);

namespace GuardVid\Resource;

use GuardVid\Client;
use GuardVid\Http\Multipart;

/** The picture shown before a video plays. */
final class Poster extends Resource
{
    private const LARGEST = 10 * 1024 * 1024;
    private const TYPES = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

    /**
     * Uses a JPG, PNG or WebP of up to 10 MB.
     *
     * @return array<array-key,mixed>
     */
    public function upload(string $videoId, string $path): array
    {
        $type = self::TYPES[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? 'application/octet-stream';
        $form = (new Multipart())->file('file', basename($path), $type, self::read($path, self::LARGEST));
        return $this->client->request('PUT', Client::path('videos', $videoId, 'poster'), ['form' => $form]);
    }

    /**
     * Takes the picture from a moment of the video.
     *
     * @return array<array-key,mixed>
     */
    public function fromVideo(string $videoId, float $atSeconds): array
    {
        return $this->client->request('PUT', Client::path('videos', $videoId, 'poster'), ['json' => ['atSeconds' => $atSeconds]]);
    }

    /**
     * Goes back to the picture GuardVid chose.
     *
     * @return array<array-key,mixed>
     */
    public function reset(string $videoId): array
    {
        return $this->client->request('DELETE', Client::path('videos', $videoId, 'poster'));
    }
}
