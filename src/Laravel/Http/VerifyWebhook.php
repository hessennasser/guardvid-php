<?php

declare(strict_types=1);

namespace GuardVid\Laravel\Http;

use Closure;
use GuardVid\Exception\InvalidSignatureException;
use GuardVid\Webhook;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Lets a webhook through only when GuardVid signed it. */
final class VerifyWebhook
{
    /** Where the checked event waits for the controller. */
    public const EVENT = 'guardvid.event';

    /** @var Repository */
    private $config;

    public function __construct(Repository $config)
    {
        $this->config = $config;
    }

    /** @return mixed */
    public function handle(Request $request, Closure $next)
    {
        $secret = $this->config->get('guardvid.webhook_secret');
        if (!is_string($secret) || $secret === '') {
            throw new \LogicException('Set GUARDVID_WEBHOOK_SECRET in .env to receive GuardVid webhooks.');
        }
        try {
            $event = Webhook::parse($request->getContent(), (string) $request->headers->get('GuardVid-Signature'), $secret);
        } catch (InvalidSignatureException $problem) {
            return new JsonResponse(['message' => $problem->getMessage()], 400);
        }
        $request->attributes->set(self::EVENT, $event);
        return $next($request);
    }
}
