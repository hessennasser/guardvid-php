<?php

declare(strict_types=1);

namespace GuardVid\Resource;

use GuardVid\Client;
use GuardVid\Options;

/** The devices students watch on. Permissions: students.read and students.write. */
final class Devices extends Resource
{
    /**
     * Students with their devices, and your device limit.
     *
     * @param array<string,mixed> $filters search (name, email or id), page, limit.
     * @return array<array-key,mixed>
     */
    public function list(array $filters = []): array
    {
        Options::check($filters, ['search', 'page', 'limit']);
        return $this->client->request('GET', '/student-devices', ['query' => $filters]);
    }

    /** Frees one device, so the student can use another. */
    public function release(string $deviceId): void
    {
        $this->client->send('DELETE', Client::path('student-devices', $deviceId));
    }

    /**
     * Frees every device of one student.
     *
     * @param array<string,mixed> $student viewerId, or viewerEmail when the passes have no viewerId.
     * @return int How many were freed.
     */
    public function releaseAll(array $student): int
    {
        Options::check($student, ['viewerId', 'viewerEmail']);
        $answer = $this->client->request('POST', '/student-devices/release-all', ['json' => (object) $student]);
        return isset($answer['released']) && is_numeric($answer['released']) ? (int) $answer['released'] : 0;
    }
}
