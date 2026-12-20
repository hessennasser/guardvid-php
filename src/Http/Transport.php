<?php

declare(strict_types=1);

namespace GuardVid\Http;

use GuardVid\Exception\ConnectionException;

/**
 * Sends one HTTP request. Give your own to use another HTTP client.
 *
 * It must not follow redirects (the API key would go to another address) and
 * must not retry: the client does that.
 */
interface Transport
{
    /**
     * @throws ConnectionException When there was no answer. Any answer, also an error, is returned.
     */
    public function send(Request $request): Response;
}
