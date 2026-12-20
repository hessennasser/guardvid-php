<?php

declare(strict_types=1);

namespace GuardVid\Laravel\View;

use GuardVid\Client;
use GuardVid\Laravel\Http\PassController;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Routing\UrlGenerator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Component;

/** <x-guardvid-player :video="$lesson->video_id" /> */
final class Player extends Component
{
    /** @var string */
    public $script;

    /** @var string */
    public $elementId;

    /** @var string */
    public $settings;

    /** @var string|null */
    public $nonce;

    /**
     * @param string $video The id of the video.
     * @param string|null $lang ar or en. The language of your app when left out.
     * @param string|null $nonce For a Content Security Policy that asks for one.
     * @param array<string,mixed> $options More options of the player.
     */
    public function __construct(
        Repository $config,
        UrlGenerator $url,
        string $video,
        ?string $lang = null,
        ?string $nonce = null,
        array $options = []
    ) {
        if (!Route::has(PassController::ROUTE)) {
            throw new \LogicException('Add Route::guardvidPasses() to routes/web.php to use the GuardVid player.');
        }
        $script = $config->get('guardvid.player_url');
        $base = $config->get('guardvid.base_url');
        $this->script = is_string($script) ? $script : '';
        $this->elementId = 'guardvid-' . bin2hex(random_bytes(6));
        $this->nonce = $nonce;

        // The player adds "/<video id>" itself. Without the domain, so that it
        // is always the site in the address bar.
        $endpoint = $url->route(PassController::ROUTE, ['guardvidVideo' => $video], false);
        $lang = $lang ?? (strncmp(app()->getLocale(), 'ar', 2) === 0 ? 'ar' : 'en');
        $this->settings = (string) json_encode([
            'id' => $this->elementId,
            'video' => $video,
            'options' => $options + [
                'embedTokenEndpoint' => substr($endpoint, 0, (int) strrpos($endpoint, '/')),
                'apiBaseUrl' => (string) preg_replace('#/v1/?$#', '', is_string($base) ? $base : Client::BASE_URL),
                'forensicWatermark' => true,
                'lang' => $lang,
            ],
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
    }

    public function render(): View
    {
        return view('guardvid::player');
    }
}
