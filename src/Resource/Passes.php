<?php

declare(strict_types=1);

namespace GuardVid\Resource;

use GuardVid\Client;
use GuardVid\Options;

/** Viewing passes. Permission: videos.stream. */
final class Passes extends Resource
{
    /** The API's own default is 5 minutes, which ends in the middle of a lesson. */
    public const DEFAULT_MINUTES = 120;

    /**
     * Makes a pass for one student. Send the answer to the player as it is.
     *
     * Take the student's details from your own login, never from the browser.
     * Options: viewerId (your own id for the student, always the same),
     * viewerName, viewerEmail, expiresInMinutes (1 to 43200; 120 when left
     * out; longer than the lesson, with time for pauses), maxViews,
     * idempotencyKey.
     *
     * @param string|string[] $allowedDomain Your site, such as https://academy.example.com, or up to 10 of them.
     * @param array<string,mixed> $options
     * @return array<array-key,mixed> tokenId, playerUrl, expiresAt and more.
     */
    public function create(string $videoId, $allowedDomain, array $options = []): array
    {
        $fields = ['viewerId', 'viewerName', 'viewerEmail', 'expiresInMinutes', 'maxViews'];
        Options::check($options, array_merge($fields, ['idempotencyKey']));
        $body = Options::only($options, $fields) + ['expiresInMinutes' => self::DEFAULT_MINUTES];
        if (isset($body['viewerId']) && is_int($body['viewerId'])) {
            $body['viewerId'] = (string) $body['viewerId'];
        }
        return $this->client->request('POST', Client::path('videos', $videoId, 'embed-token'), [
            'json' => ['allowedDomain' => is_array($allowedDomain) ? array_values($allowedDomain) : $allowedDomain] + $body,
        ] + Options::only($options, ['idempotencyKey']));
    }

    /** Stops a pass: it plays nowhere any more. */
    public function stop(string $videoId, string $tokenId): void
    {
        $this->client->send('DELETE', Client::path('videos', $videoId, 'embed-token', $tokenId));
    }

    /**
     * The passes this API key made.
     *
     * @return array<array-key,mixed>
     */
    public function list(): array
    {
        return $this->client->request('GET', '/videos/embed-tokens/by-api-key');
    }
}
