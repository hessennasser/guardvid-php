<?php

declare(strict_types=1);

namespace GuardVid\Laravel\Facades;

use GuardVid\Client;
use GuardVid\Laravel\WatchRule;
use Illuminate\Support\Facades\Facade;

/**
 * @method static \GuardVid\Client inSpace(string $space)
 * @method static \GuardVid\Resource\Passes passes()
 * @method static \GuardVid\Resource\Videos videos()
 * @method static \GuardVid\Resource\LiveLessons liveLessons()
 * @method static \GuardVid\Resource\Transfers uploads()
 * @method static \GuardVid\Resource\Transfers imports()
 * @method static \GuardVid\Resource\Subtitles subtitles()
 * @method static \GuardVid\Resource\Chapters chapters()
 * @method static \GuardVid\Resource\Poster poster()
 * @method static \GuardVid\Resource\Folders folders()
 * @method static \GuardVid\Resource\Spaces spaces()
 * @method static \GuardVid\Resource\Usage usage()
 * @method static \GuardVid\Resource\Students students()
 * @method static \GuardVid\Resource\Devices devices()
 * @method static \GuardVid\Resource\Webhooks webhooks()
 * @method static array<array-key,mixed> request(string $method, string $path, array<string,mixed> $options = [])
 */
final class GuardVid extends Facade
{
    /**
     * Sets who may watch. Call it in the boot method of a service provider.
     *
     * The function gets the logged-in user, the id of the video and the
     * request. It returns true to let the student watch, or an array to change
     * the pass too (viewerId, viewerName, viewerEmail, expiresInMinutes,
     * maxViews). Anything else is a no.
     *
     * @param callable(mixed, string, \Illuminate\Http\Request): mixed $rule
     */
    public static function whoMayWatch(callable $rule): void
    {
        $app = self::getFacadeApplication();
        if ($app === null) {
            throw new \LogicException('Laravel is not running yet. Call whoMayWatch() in the boot method of a service provider.');
        }
        $app->make(WatchRule::class)->set($rule);
    }

    /**
     * Sets who may watch a live lesson. Without it nobody gets a live pass:
     * the rule of whoMayWatch() is not asked about live lessons.
     *
     * The function gets the logged-in user, the id of the live lesson and the
     * request. It returns true to let the student watch, or an array to change
     * the pass too (viewerId, viewerName, viewerEmail, expiresInMinutes).
     * Anything else is a no.
     *
     * @param callable(mixed, string, \Illuminate\Http\Request): mixed $rule
     */
    public static function whoMayWatchLive(callable $rule): void
    {
        $app = self::getFacadeApplication();
        if ($app === null) {
            throw new \LogicException('Laravel is not running yet. Call whoMayWatchLive() in the boot method of a service provider.');
        }
        $app->make(WatchRule::class)->setLive($rule);
    }

    protected static function getFacadeAccessor(): string
    {
        return Client::class;
    }
}
