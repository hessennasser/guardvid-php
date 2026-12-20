<?php

declare(strict_types=1);

namespace GuardVid;

use GuardVid\Exception\InvalidSignatureException;

/** Reads the webhooks GuardVid sends you. */
final class Webhook
{
    /**
     * Checks that GuardVid sent this now, and returns the event.
     *
     * @param string $rawBody The body as it arrived: file_get_contents('php://input'). Not decoded and encoded again.
     * @param string $signatureHeader The header GuardVid-Signature.
     * @param string $secret The webhook's secret, starting with whsec_.
     * @param int $tolerance Seconds the message may be old.
     * @throws InvalidSignatureException Answer 400 and do nothing else.
     */
    public static function parse(
        string $rawBody,
        string $signatureHeader,
        #[\SensitiveParameter]
        string $secret,
        int $tolerance = 300
    ): Event {
        if ($secret === '') {
            throw new \InvalidArgumentException('The webhook secret is empty.');
        }
        $time = null;
        $signatures = [];
        foreach (explode(',', $signatureHeader) as $part) {
            [$name, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($name === 't' && ctype_digit($value) && strlen($value) < 16) {
                $time = $value;
            } elseif ($name === 'v1') {
                $signatures[] = $value;
            }
        }
        if ($time === null || !$signatures) {
            throw new InvalidSignatureException('The GuardVid-Signature header is missing or not complete.');
        }

        $expected = hash_hmac('sha256', $time . '.' . $rawBody, $secret);
        $valid = false;
        foreach ($signatures as $signature) {
            $valid = hash_equals($expected, $signature) || $valid;
        }
        if (!$valid) {
            throw new InvalidSignatureException('The signature does not match. Check the secret, and that the body is the raw one.');
        }
        if (abs(time() - (int) $time) > $tolerance) {
            throw new InvalidSignatureException('The message is too old. Check the clock of this server.');
        }

        $event = json_decode($rawBody, true);
        if (!is_array($event) || !isset($event['id'], $event['type']) || !is_string($event['id']) || !is_string($event['type'])) {
            throw new InvalidSignatureException('The body is not a GuardVid event.');
        }
        $createdAt = $event['createdAt'] ?? '';
        $data = $event['data'] ?? [];
        return new Event(
            $event['id'],
            $event['type'],
            is_string($createdAt) ? $createdAt : '',
            !empty($event['test']),
            is_array($data) ? $data : []
        );
    }
}
