<?php

declare(strict_types=1);

namespace GuardVid\Resource;

use GuardVid\Client;
use GuardVid\Options;

/**
 * Live lessons. Only for accounts whose plan has them: without it GuardVid
 * answers 403 (PermissionException), and 404 (NotFoundException) while live
 * lessons are turned off on the server.
 *
 * Permissions: videos.read, videos.write to change them, videos.stream for passes.
 */
final class LiveLessons extends Resource
{
    private const VIEWER = ['viewerId', 'viewerName', 'viewerEmail'];

    /**
     * What your plan gives, and what you used: enabled, maxViewers,
     * hoursLimit (null for no limit), hoursUsed, recording.
     *
     * @return array<array-key,mixed>
     */
    public function allowance(): array
    {
        return $this->client->request('GET', '/live-streams/allowance');
    }

    /**
     * Makes a lesson. Its `ingest` has the address and the stream key for the
     * teacher's encoder (OBS: Settings, Stream, Custom). The lesson goes live
     * when the encoder connects.
     *
     * Options: scheduledAt (when it is planned, ISO 8601, such as
     * 2027-01-10T17:00:00Z), record (keep it as a video when it ends; needs a
     * plan with recording), idempotencyKey.
     *
     * @param array<string,mixed> $options
     * @return array<array-key,mixed> The lesson: id, title, status (scheduled, live or ended), ingest and more.
     */
    public function create(string $title, array $options = []): array
    {
        Options::check($options, ['scheduledAt', 'record', 'idempotencyKey']);
        return $this->client->request('POST', '/live-streams', [
            'json' => ['title' => $title] + Options::only($options, ['scheduledAt', 'record']),
        ] + Options::only($options, ['idempotencyKey']));
    }

    /**
     * Your lessons, newest first, in the field `streams`. Without `ingest`:
     * ask for one lesson to read its stream key.
     *
     * @return array<array-key,mixed>
     */
    public function list(): array
    {
        return $this->client->request('GET', '/live-streams');
    }

    /**
     * One lesson: its state, how many are watching, and `ingest` until it ends.
     *
     * @return array<array-key,mixed>
     */
    public function get(string $lessonId): array
    {
        return $this->client->request('GET', Client::path('live-streams', $lessonId));
    }

    /**
     * Not for a lesson that has ended (ConflictException).
     *
     * @param array<string,mixed> $changes title, scheduledAt (null for no planned time), record.
     * @return array<array-key,mixed>
     */
    public function update(string $lessonId, array $changes): array
    {
        Options::check($changes, ['title', 'scheduledAt', 'record']);
        return $this->client->request('PATCH', Client::path('live-streams', $lessonId), ['json' => (object) $changes]);
    }

    /**
     * Ends the lesson: students see that it ended, and the teacher's encoder is
     * disconnected. An ended lesson cannot go live again.
     *
     * @return array<array-key,mixed>
     */
    public function end(string $lessonId): array
    {
        return $this->client->request('POST', Client::path('live-streams', $lessonId, 'end'));
    }

    /**
     * Makes a new stream key. The old one stops working for the next connection.
     *
     * @return array<array-key,mixed> The lesson, with the new key in `ingest`.
     */
    public function newStreamKey(string $lessonId): array
    {
        return $this->client->request('POST', Client::path('live-streams', $lessonId, 'stream-key'));
    }

    /** Deletes a lesson. One that is on air must be ended first (ConflictException). */
    public function delete(string $lessonId): void
    {
        $this->client->send('DELETE', Client::path('live-streams', $lessonId));
    }

    /**
     * Makes a pass for one student. Send the answer to the player as it is; the
     * player must be in live mode (`live: true`). A pass plays on one screen at
     * a time. Not for a lesson that has ended (ConflictException).
     *
     * Take the student's details from your own login, never from the browser.
     * The name is drawn over the picture, so one of viewerName, viewerEmail and
     * viewerId is needed. Options: viewerId, viewerName, viewerEmail,
     * expiresInMinutes (5 to 1440; GuardVid gives 240 when left out),
     * idempotencyKey.
     *
     * @param string $allowedDomain The one site the student watches on, such as https://academy.example.com.
     * @param array<string,mixed> $options
     * @return array<array-key,mixed> tokenId, playerUrl, expiresAt and more.
     */
    public function createPass(string $lessonId, string $allowedDomain, array $options = []): array
    {
        $fields = array_merge(self::VIEWER, ['expiresInMinutes']);
        Options::check($options, array_merge($fields, ['idempotencyKey']));
        $body = Options::only($options, $fields);
        if (isset($body['viewerId']) && is_int($body['viewerId'])) {
            $body['viewerId'] = (string) $body['viewerId'];
        }
        if (!array_filter(Options::only($body, self::VIEWER), static function ($value): bool {
            return is_string($value) && trim($value) !== '';
        })) {
            throw new \InvalidArgumentException('A live pass needs the student: viewerName, viewerEmail or viewerId.');
        }
        return $this->client->request('POST', Client::path('live-streams', $lessonId, 'passes'), [
            'json' => ['allowedDomain' => $allowedDomain] + $body,
        ] + Options::only($options, ['idempotencyKey']));
    }

    /**
     * The passes of a lesson, newest first, in the field `passes`. Each has a
     * `state`: watching, idle, stopped or expired.
     *
     * @return array<array-key,mixed>
     */
    public function passes(string $lessonId): array
    {
        return $this->client->request('GET', Client::path('live-streams', $lessonId, 'passes'));
    }

    /**
     * Stops a pass: its next request is refused.
     *
     * @return array<array-key,mixed> The pass, with `revokedAt`.
     */
    public function stopPass(string $lessonId, string $passId): array
    {
        return $this->client->request('DELETE', Client::path('live-streams', $lessonId, 'passes', $passId));
    }
}
