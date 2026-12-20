<?php

declare(strict_types=1);

namespace GuardVid\Http;

use GuardVid\Exception\ConnectionException;

/** The default transport. It needs only PHP's curl extension. */
final class CurlTransport implements Transport
{
    /**
     * Kept, so that the parts of an upload use one connection. PHP 7 has a
     * resource here.
     *
     * @var \CurlHandle|null
     */
    private $curl;

    public function send(Request $request): Response
    {
        if (!$this->curl) {
            $this->curl = curl_init() ?: null;
        }
        if (!$this->curl) {
            throw new ConnectionException('PHP could not start curl.');
        }
        $curl = $this->curl;
        curl_reset($curl);

        $sent = [];
        foreach ($request->getHeaders() as $name => $value) {
            $sent[] = $name . ': ' . $value;
        }
        // Without this curl waits for "100 Continue" before a large body.
        $sent[] = 'Expect:';

        $url = $request->getUrl();
        $method = $request->getMethod();
        if ($url === '' || $method === '') {
            throw new \InvalidArgumentException('A request needs an address and a method.');
        }
        $headers = [];
        $options = [
            CURLOPT_URL => $url,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $sent,
            CURLOPT_RETURNTRANSFER => true,
            // A redirect would carry the key to another address.
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT_MS => (int) ($request->getConnectTimeout() * 1000),
            CURLOPT_TIMEOUT_MS => (int) ($request->getTimeout() * 1000),
            CURLOPT_NOSIGNAL => true,
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$headers): int {
                if (strncmp($line, 'HTTP/', 5) === 0) {
                    $headers = [];
                } elseif (strpos($line, ':') !== false) {
                    [$name, $value] = explode(':', $line, 2);
                    $headers[trim($name)] = trim($value);
                }
                return strlen($line);
            },
        ];
        if ($method === 'HEAD') {
            $options[CURLOPT_NOBODY] = true;
        } elseif ($request->getBody() !== null) {
            $options[CURLOPT_POSTFIELDS] = $request->getBody();
        }
        curl_setopt_array($curl, $options);

        $body = curl_exec($curl);
        if (curl_errno($curl) !== 0) {
            throw new ConnectionException('GuardVid did not answer: ' . curl_error($curl));
        }
        return new Response((int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE), $headers, is_string($body) ? $body : '');
    }
}
