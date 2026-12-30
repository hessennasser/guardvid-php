<?php

declare(strict_types=1);

namespace GuardVid\Laravel\Http;

use GuardVid\Client;
use GuardVid\Exception\ConflictException;
use GuardVid\Exception\GuardVidException;
use GuardVid\Laravel\WatchRule;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Gives the player a pass, when the app's rule says that this student may watch. */
final class PassController
{
    public const ROUTE = 'guardvid.pass';
    public const LIVE_ROUTE = 'guardvid.live-pass';

    public function __invoke(
        Request $request,
        string $guardvidVideo,
        WatchRule $rule,
        Repository $config,
        ExceptionHandler $errors
    ): JsonResponse {
        // Every pass has a name on it, so a visitor never gets one.
        $user = $request->user();
        if ($user === null) {
            return self::refuse('Please log in to watch this video.', 401);
        }
        $options = $rule->ask($user, $guardvidVideo, $request);
        if ($options === null) {
            return self::refuse('Your account does not have access to this video.', 403);
        }

        // Nothing is read from the body of the request: the student controls it.
        $minutes = $config->get('guardvid.pass_minutes');
        $options += self::viewer($user) + (is_numeric($minutes) ? ['expiresInMinutes' => (int) $minutes] : []);
        $sites = $config->get('guardvid.allowed_domains') ?: $config->get('app.url');
        $sites = array_values(array_filter((array) $sites, 'is_string'));
        try {
            $pass = app(Client::class)->passes()->create($guardvidVideo, count($sites) === 1 ? $sites[0] : $sites, $options);
        } catch (GuardVidException $problem) {
            // The reason is for you, in the log. It can speak of your plan or key.
            $errors->report($problem);
            return self::refuse('This video cannot be played right now.', 502);
        }
        return new JsonResponse($pass, 200, ['Cache-Control' => 'no-store']);
    }

    /**
     * The same for a live lesson, by the rule of whoMayWatchLive(). A live pass
     * is for one site: of several in the settings, the one the student is on.
     */
    public function live(
        Request $request,
        string $guardvidLesson,
        WatchRule $rule,
        Repository $config,
        ExceptionHandler $errors
    ): JsonResponse {
        $user = $request->user();
        if ($user === null) {
            return self::refuse('Please log in to watch this lesson.', 401);
        }
        $options = $rule->askLive($user, $guardvidLesson, $request);
        if ($options === null) {
            return self::refuse('Your account does not have access to this lesson.', 403);
        }

        $minutes = $config->get('guardvid.live_pass_minutes');
        $options += self::viewer($user) + (is_numeric($minutes) ? ['expiresInMinutes' => (int) $minutes] : []);
        $sites = $config->get('guardvid.allowed_domains') ?: $config->get('app.url');
        $sites = array_values(array_filter((array) $sites, 'is_string'));
        $site = $sites[0] ?? '';
        foreach ($sites as $one) {
            if (strcasecmp((string) parse_url($one, PHP_URL_HOST), $request->getHost()) === 0) {
                $site = $one;
            }
        }
        try {
            $pass = app(Client::class)->liveLessons()->createPass($guardvidLesson, $site, $options);
        } catch (ConflictException $problem) {
            if (strncmp($problem->getErrorCode(), 'IDEMPOTENCY', 11) !== 0) {
                return self::refuse('This live lesson has ended.', 409);
            }
            $errors->report($problem);
            return self::refuse('This lesson cannot be played right now.', 502);
        } catch (GuardVidException $problem) {
            // Also when live lessons are not in your plan (403) or are turned off (404).
            $errors->report($problem);
            return self::refuse('This lesson cannot be played right now.', 502);
        }
        return new JsonResponse($pass, 200, ['Cache-Control' => 'no-store']);
    }

    /**
     * @param mixed $user
     * @return array<string,string>
     */
    private static function viewer($user): array
    {
        $id = is_object($user) && method_exists($user, 'getAuthIdentifier') ? $user->getAuthIdentifier() : null;
        $viewer = ['viewerId' => is_scalar($id) ? (string) $id : ''];
        $name = is_object($user) ? ($user->name ?? null) : null;
        if (is_string($name) && trim($name) !== '') {
            preg_match('/^.{0,100}/us', trim($name), $start);
            $viewer['viewerName'] = $start[0] ?? '';
        }
        $email = is_object($user) ? ($user->email ?? null) : null;
        if (is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $viewer['viewerEmail'] = $email;
        }
        return array_filter($viewer, static function (string $value): bool {
            return $value !== '';
        });
    }

    /** The player shows the field `error` to the student. */
    private static function refuse(string $message, int $status): JsonResponse
    {
        $message = __($message);
        return new JsonResponse(['error' => $message, 'message' => $message], $status, ['Cache-Control' => 'no-store']);
    }
}
