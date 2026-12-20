<?php

declare(strict_types=1);

namespace GuardVid\Resource;

use GuardVid\Client;
use GuardVid\Http\Multipart;
use GuardVid\Options;

/** Subtitles, one for each language. */
final class Subtitles extends Resource
{
    private const LARGEST = 2 * 1024 * 1024;

    /** @return array<array-key,mixed> */
    public function list(string $videoId): array
    {
        return $this->client->request('GET', Client::path('videos', $videoId, 'subtitles'));
    }

    /** The subtitles in one language, as WebVTT text. */
    public function get(string $videoId, string $language): string
    {
        return $this->client->send('GET', Client::path('videos', $videoId, 'subtitles', $language))->getBody();
    }

    /**
     * Adds or replaces the subtitles in one language from an SRT or WebVTT file of up to 2 MB.
     *
     * @param array<string,mixed> $options label (the name students see), isDefault.
     * @return array<array-key,mixed>
     */
    public function upload(string $videoId, string $language, string $path, array $options = []): array
    {
        return $this->set($videoId, $language, self::read($path, self::LARGEST), $options);
    }

    /**
     * The same, from SRT or WebVTT text.
     *
     * @param array<string,mixed> $options label, isDefault.
     * @return array<array-key,mixed>
     */
    public function set(string $videoId, string $language, string $text, array $options = []): array
    {
        Options::check($options, ['label', 'isDefault']);
        $form = new Multipart();
        foreach ($options as $name => $value) {
            $form->field($name, $value);
        }
        $vtt = strpos(substr($text, 0, 16), 'WEBVTT') !== false;
        $form->file('file', $vtt ? 'subtitles.vtt' : 'subtitles.srt', $vtt ? 'text/vtt' : 'application/x-subrip', $text);
        return $this->client->request('PUT', Client::path('videos', $videoId, 'subtitles', $language), ['form' => $form]);
    }

    public function delete(string $videoId, string $language): void
    {
        $this->client->send('DELETE', Client::path('videos', $videoId, 'subtitles', $language));
    }
}
