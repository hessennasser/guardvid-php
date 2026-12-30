<?php

declare(strict_types=1);

namespace GuardVid\Resource;

use GuardVid\Client;
use GuardVid\Exception\ApiException;
use GuardVid\Exception\ConnectionException;
use GuardVid\Exception\GuardVidException;
use GuardVid\Exception\UploadInterruptedException;
use GuardVid\Options;

/**
 * Sends a file in parts with the tus protocol 1.0.0 (tus.io).
 *
 * @internal Use Videos::uploadLarge().
 */
final class PartsUpload extends Resource
{
    private const DETAILS = ['title', 'description', 'folderId', 'tags', 'protectionProfile', 'contentType', 'qualities'];
    /** Tries in a row in which not one byte arrived. */
    private const TRIES = 6;

    /**
     * @param array<string,mixed> $details
     * @return array<array-key,mixed>
     */
    public function send(string $path, array $details): array
    {
        Options::check($details, array_merge(self::DETAILS, ['onProgress', 'onStart', 'resume', 'chunkSize']));
        $size = is_file($path) ? filesize($path) : false;
        $file = $size ? @fopen($path, 'rb') : false;
        if (!$size || !$file) {
            throw new \InvalidArgumentException('This file is missing, empty or not readable: ' . $path);
        }

        try {
            $id = Options::text($details, 'resume');
            if ($id === '') {
                $id = $this->start($path, $size, $details);
                if (is_callable($details['onStart'] ?? null)) {
                    $details['onStart']($id);
                }
                $sent = 0;
            } else {
                $sent = $this->arrived($id, $size);
            }
            $this->parts($file, $id, $sent, $size, $details);
        } finally {
            fclose($file);
        }
        return $this->client->uploads()->get($id);
    }

    /**
     * Tells GuardVid about the file, and gets the id of the upload.
     *
     * @param array<string,mixed> $details
     */
    private function start(string $path, int $size, array $details): string
    {
        $about = ['filename' => basename($path)] + Options::only($details, self::DETAILS);
        $metadata = [];
        foreach ($about as $name => $value) {
            $value = is_array($value) ? implode(',', array_filter($value, 'is_scalar')) : $value;
            if (is_scalar($value) && (string) $value !== '') {
                $metadata[] = $name . ' ' . base64_encode((string) $value);
            }
        }
        $response = $this->client->send('POST', '/uploads', ['headers' => [
            'Tus-Resumable' => '1.0.0',
            'Upload-Length' => (string) $size,
            'Upload-Metadata' => implode(',', $metadata),
        ]]);
        // Only the id is taken: the key is never sent to an address from an answer.
        $id = basename((string) parse_url((string) $response->getHeader('Location'), PHP_URL_PATH));
        if ($id === '') {
            throw ApiException::of('GuardVid did not say where to send the file.', $response->getStatus(), 'UNEXPECTED_ANSWER');
        }
        return $id;
    }

    /** How many bytes have arrived. */
    private function arrived(string $id, int $size): int
    {
        try {
            $response = $this->client->send('HEAD', Client::path('uploads', $id), ['headers' => ['Tus-Resumable' => '1.0.0']]);
        } catch (ApiException $problem) {
            // An answer to HEAD has no body, so ask for the reason.
            if ($problem->getStatus() === 410) {
                $upload = $this->client->uploads()->get($id);
                throw ApiException::of(
                    Options::text($upload, 'message', 'This upload has ended. Start it again.'),
                    410,
                    Options::text($upload, 'failure', 'UPLOAD_ENDED')
                );
            }
            throw $problem;
        }
        $length = $response->getHeader('Upload-Length');
        if ($length !== null && (int) $length !== $size) {
            throw new \InvalidArgumentException('This is not the file the upload started with: its size is different.');
        }
        return (int) $response->getHeader('Upload-Offset');
    }

    /**
     * @param open-resource $file
     * @param array<string,mixed> $details
     */
    private function parts($file, string $id, int $sent, int $size, array $details): void
    {
        $chunk = (int) Options::number($details, 'chunkSize', 8 * 1024 * 1024, 1);
        $onProgress = is_callable($details['onProgress'] ?? null) ? $details['onProgress'] : static function (): void {
        };
        $failed = 0;
        $onProgress($sent, $size);
        while ($sent < $size) {
            $before = $sent;
            try {
                // After a break only GuardVid knows how much arrived.
                if ($failed > 0) {
                    $sent = $this->arrived($id, $size);
                }
                if ($sent < $size) {
                    $sent = $this->part($file, $id, $sent, min($chunk, $size - $sent));
                }
                $failed = 0;
            } catch (GuardVidException $problem) {
                $failed = $sent > $before ? 1 : $failed + 1;
                $wait = $problem instanceof ApiException ? $problem->getRetryAfter() : null;
                if (!self::passing($problem)) {
                    throw $problem;
                }
                $busy = $problem instanceof ApiException && Client::busy($problem);
                if ($failed >= self::TRIES || !$this->client->pause($failed - 1, $wait, $busy)) {
                    throw new UploadInterruptedException($id, $problem);
                }
            }
            if ($sent !== $before) {
                $onProgress($sent, $size);
            }
        }
    }

    /**
     * Sends one part and returns how much has arrived in all.
     *
     * @param open-resource $file
     */
    private function part($file, string $id, int $offset, int $length): int
    {
        $bytes = fseek($file, $offset) === 0 ? stream_get_contents($file, $length) : false;
        if ($bytes === false || strlen($bytes) !== $length) {
            throw new \RuntimeException('The file changed or became unreadable during the upload.');
        }
        $response = $this->client->send('PATCH', Client::path('uploads', $id), [
            'headers' => [
                'Tus-Resumable' => '1.0.0',
                'Upload-Offset' => (string) $offset,
                'Content-Type' => 'application/offset+octet-stream',
            ],
            'body' => $bytes,
            // Sending the same part again is wrong when some of it arrived.
            'once' => true,
        ]);
        $now = $response->getHeader('Upload-Offset');
        return $now !== null ? (int) $now : $offset + $length;
    }

    /** Whether it can go away by trying again. */
    private static function passing(GuardVidException $problem): bool
    {
        return $problem instanceof ConnectionException
            || ($problem instanceof ApiException && (
                $problem->getStatus() >= 500
                || $problem->getStatus() === 429
                || in_array($problem->getErrorCode(), ['UPLOAD_OFFSET', 'UPLOAD_PART_INTERRUPTED'], true)
            ));
    }
}
