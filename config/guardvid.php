<?php

return [

    /*
     * Your API key, from API keys in the GuardVid dashboard. It needs the
     * permission videos.stream, and more for what else you use. Keep it in .env.
     */
    'key' => env('GUARDVID_API_KEY'),

    'base_url' => env('GUARDVID_BASE_URL', 'https://api.guardvid.com/v1'),

    /* Seconds for one request, and more tries when GuardVid did not answer. */
    'timeout' => 15,
    'retries' => 2,

    /*
     * The sites where the videos play, separated by commas in .env, up to 10.
     * Without it, the address in APP_URL.
     */
    'allowed_domains' => array_values(array_filter(array_map('trim', explode(',', (string) env('GUARDVID_DOMAINS', ''))))),

    /*
     * Minutes a viewing pass lasts. Playback stops when it ends, so it must be
     * longer than your longest lesson, with time for pauses.
     */
    'pass_minutes' => 120,

    /* The secret of your webhook, starting with whsec_. */
    'webhook_secret' => env('GUARDVID_WEBHOOK_SECRET'),

    /*
     * The player. Keep the version in the address, so that a new one does not
     * change your pages by surprise. You can also serve the file yourself.
     */
    'player_url' => 'https://cdn.jsdelivr.net/npm/@guardvideo/player-sdk@3.17.1/dist/vanilla/guardvideo-player.min.js',

];
