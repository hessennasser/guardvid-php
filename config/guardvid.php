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

    /*
     * Minutes a pass for a live lesson lasts, from 5 to 1440. Only for accounts
     * whose plan has live lessons.
     */
    'live_pass_minutes' => 240,

    /* The secret of your webhook, starting with whsec_. */
    'webhook_secret' => env('GUARDVID_WEBHOOK_SECRET'),

    /*
     * The player. This address always gives the newest version 3, so fixes and
     * security updates need no change on your side. You can also serve a file
     * yourself, or pin one version on a CDN.
     */
    'player_url' => 'https://guardvid.com/player/v3/guardvideo-player.min.js',

    /*
     * For a file that never changes: its hash, and the browser runs the player
     * only if the file it got has it (Subresource Integrity). Null with the
     * address above, whose file is updated.
     */
    'player_integrity' => null,

];
