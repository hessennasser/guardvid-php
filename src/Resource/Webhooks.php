<?php

declare(strict_types=1);

namespace GuardVid\Resource;

use GuardVid\Client;
use GuardVid\Options;

/** Addresses of yours that hear about events. Permission: webhooks.write. */
final class Webhooks extends Resource
{
    /** @return array<array-key,mixed> */
    public function list(): array
    {
        return $this->client->request('GET', '/webhooks');
    }

    /** @return array<array-key,mixed> */
    public function get(string $webhookId): array
    {
        return $this->client->request('GET', Client::path('webhooks', $webhookId));
    }

    /**
     * Adds an address. Save `secret` from the answer now: it is shown only once.
     *
     * @param string $url A public https address.
     * @param string[] $events Types of events, such as Event::VIDEO_READY.
     * @return array<array-key,mixed>
     */
    public function create(string $url, array $events, ?string $name = null): array
    {
        return $this->client->request('POST', '/webhooks', [
            'json' => ['url' => $url, 'events' => array_values($events)] + ($name !== null ? ['name' => $name] : []),
        ]);
    }

    /**
     * @param array<string,mixed> $changes url, name, events, active.
     * @return array<array-key,mixed>
     */
    public function update(string $webhookId, array $changes): array
    {
        Options::check($changes, ['url', 'name', 'events', 'active']);
        return $this->client->request('PATCH', Client::path('webhooks', $webhookId), ['json' => (object) $changes]);
    }

    public function delete(string $webhookId): void
    {
        $this->client->send('DELETE', Client::path('webhooks', $webhookId));
    }

    /**
     * Makes a new secret, shown only once. The old one stops at once.
     *
     * @return array<array-key,mixed>
     */
    public function newSecret(string $webhookId): array
    {
        return $this->client->request('POST', Client::path('webhooks', $webhookId, 'secret'));
    }

    /** Sends the event webhook.test to the address within a few seconds. */
    public function test(string $webhookId): void
    {
        $this->client->send('POST', Client::path('webhooks', $webhookId, 'test'));
    }

    /**
     * What was sent in the last 30 days, newest first, and how it went.
     *
     * @return array<array-key,mixed>
     */
    public function deliveries(string $webhookId, int $page = 1, int $limit = 20): array
    {
        return $this->client->request('GET', Client::path('webhooks', $webhookId, 'deliveries'), [
            'query' => ['page' => $page, 'limit' => $limit],
        ]);
    }

    /** Sends one of them again. */
    public function resend(string $webhookId, string $deliveryId): void
    {
        $this->client->send('POST', Client::path('webhooks', $webhookId, 'deliveries', $deliveryId, 'resend'));
    }
}
