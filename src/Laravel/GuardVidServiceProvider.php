<?php

declare(strict_types=1);

namespace GuardVid\Laravel;

use GuardVid\Client;
use GuardVid\Laravel\Http\PassController;
use GuardVid\Laravel\Http\VerifyWebhook;
use GuardVid\Laravel\Http\WebhookController;
use GuardVid\Laravel\View\Player;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class GuardVidServiceProvider extends ServiceProvider
{
    private const CONFIG = __DIR__ . '/../../config/guardvid.php';

    public function register(): void
    {
        $this->mergeConfigFrom(self::CONFIG, 'guardvid');

        $this->app->singleton(WatchRule::class);
        $this->app->singleton(Client::class, static function (Application $app): Client {
            /** @var array<string,mixed> $config */
            $config = $app->make(Repository::class)->get('guardvid');
            $key = $config['key'] ?? '';
            if (!is_string($key) || $key === '') {
                throw new \LogicException('Set GUARDVID_API_KEY in .env to use GuardVid.');
            }
            return new Client($key, [
                'base_url' => $config['base_url'] ?? Client::BASE_URL,
                'timeout' => $config['timeout'] ?? 15,
                'retries' => $config['retries'] ?? 2,
            ]);
        });
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__ . '/../../resources/views', 'guardvid');
        $this->loadJsonTranslationsFrom(__DIR__ . '/../../lang');
        Blade::component(Player::class, 'guardvid-player');

        if ($this->app->runningInConsole()) {
            $this->publishes([self::CONFIG => $this->app->configPath('guardvid.php')], 'guardvid-config');
            $this->publishes([__DIR__ . '/../../resources/views' => $this->app->resourcePath('views/vendor/guardvid')], 'guardvid-views');
        }

        // The player sends its request without Laravel's CSRF token. The answer
        // cannot be read from another site, and the session cookie of Laravel is
        // not sent with another site's POST (same_site is lax), so it is not needed.
        Route::macro('guardvidPasses', function (string $path = 'guardvid/pass') {
            return Route::post(trim($path, '/') . '/{guardvidVideo}', PassController::class)
                ->whereUuid('guardvidVideo')
                ->withoutMiddleware([VerifyCsrfToken::class, 'Illuminate\Foundation\Http\Middleware\ValidateCsrfToken'])
                ->name(PassController::ROUTE);
        });

        Route::macro('guardvidLivePasses', function (string $path = 'guardvid/live-pass') {
            return Route::post(trim($path, '/') . '/{guardvidLesson}', [PassController::class, 'live'])
                ->whereUuid('guardvidLesson')
                ->withoutMiddleware([VerifyCsrfToken::class, 'Illuminate\Foundation\Http\Middleware\ValidateCsrfToken'])
                ->name(PassController::LIVE_ROUTE);
        });

        Route::macro('guardvidWebhook', function (string $path = 'guardvid/webhook') {
            return Route::post($path, WebhookController::class)
                ->withoutMiddleware([VerifyCsrfToken::class, 'Illuminate\Foundation\Http\Middleware\ValidateCsrfToken'])
                ->middleware(VerifyWebhook::class)
                ->name('guardvid.webhook');
        });
    }
}
