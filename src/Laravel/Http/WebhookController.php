<?php

declare(strict_types=1);

namespace GuardVid\Laravel\Http;

use GuardVid\Event;
use GuardVid\Laravel\Events\LessonCompleted;
use GuardVid\Laravel\Events\SharingSuspected;
use GuardVid\Laravel\Events\UsageWarning;
use GuardVid\Laravel\Events\VideoFailed;
use GuardVid\Laravel\Events\VideoReady;
use GuardVid\Laravel\Events\WebhookReceived;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Fires a Laravel event for each webhook, once. */
final class WebhookController
{
    private const EVENTS = [
        Event::VIDEO_READY => VideoReady::class,
        Event::VIDEO_FAILED => VideoFailed::class,
        Event::LESSON_COMPLETED => LessonCompleted::class,
        Event::USAGE_WARNING => UsageWarning::class,
        Event::SHARING_SUSPECTED => SharingSuspected::class,
    ];
    /** GuardVid tries again for about two days. */
    private const REMEMBER_SECONDS = 7 * 86400;

    public function __invoke(Request $request, Dispatcher $events, Repository $cache): JsonResponse
    {
        $event = $request->attributes->get(VerifyWebhook::EVENT);
        if (!$event instanceof Event) {
            throw new \LogicException('The GuardVid webhook route needs the middleware ' . VerifyWebhook::class);
        }
        $seen = 'guardvid:event:' . hash('sha256', $event->id);
        if (!$cache->add($seen, true, self::REMEMBER_SECONDS)) {
            return new JsonResponse(['received' => true, 'repeated' => true]);
        }
        try {
            $events->dispatch(new WebhookReceived($event));
            $kind = self::EVENTS[$event->type] ?? null;
            if ($kind !== null) {
                $events->dispatch(new $kind($event));
            }
        } catch (\Throwable $problem) {
            // GuardVid sees the error and sends it again: it must not look done.
            $cache->forget($seen);
            throw $problem;
        }
        return new JsonResponse(['received' => true]);
    }
}
