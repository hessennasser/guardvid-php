# GuardVid for PHP

Use GuardVid from a PHP server: give students viewing passes, upload videos, read
what students watched, and receive webhooks. It also has what a Laravel app
needs.

- PHP 7.4 or newer, with the `curl` and `json` extensions. Nothing else.
- Laravel 9, 10, 11 or 12 for the Laravel part.

**Your API key stays on your server.** It can read and change your videos. Never
print it in a page, in JavaScript or in an app. The browser only gets a viewing
pass, which plays one video, on your site, for a limited time.

## Install

```
composer require guardvid/guardvid-php
```

## Plain PHP: play a lesson

Make an API key in your GuardVid dashboard. For viewing passes it needs only the
permission `videos.stream`.

**1. A page of yours gives the pass.** Save it as `pass.php`:

```php
<?php
require 'vendor/autoload.php';

session_start();
$student = $_SESSION['student'] ?? null;             // your own login
$videoId = basename($_SERVER['PATH_INFO'] ?? '');    // the player asks for /pass.php/<video id>

// Your own rule. Without it, anyone could watch.
if (!$student || !student_bought_video($student['id'], $videoId)) {
    http_response_code(403);
    exit(json_encode(['error' => 'Your account does not have access to this video.']));
}

$guardvid = new GuardVid\Client(getenv('GUARDVID_API_KEY'));
$pass = $guardvid->passes()->create($videoId, 'https://academy.example.com', [
    'viewerId' => $student['id'],        // always the same for one student
    'viewerName' => $student['name'],    // shown over the video
    'viewerEmail' => $student['email'],
    'expiresInMinutes' => 120,
]);

header('Content-Type: application/json');
header('Cache-Control: no-store');
echo json_encode($pass);
```

**2. The lesson page shows the player:**

```html
<div id="lesson" style="aspect-ratio: 16 / 9"></div>
<script src="https://cdn.jsdelivr.net/npm/@guardvideo/player-sdk@3.16.1/dist/vanilla/guardvideo-player.min.js"></script>
<script>
    GuardVideoPlayer.create('lesson', 'THE-VIDEO-ID', {
        embedTokenEndpoint: '/pass.php',
        apiBaseUrl: 'https://api.guardvid.com',
    });
</script>
```

A pass lasts 120 minutes when you do not say otherwise. Playback stops when it
ends, so make it longer than the lesson, with time for pauses. Is your site open
both with and without `www`? Give both:
`['https://academy.example.com', 'https://www.academy.example.com']`.

`$guardvid->passes()->stop($videoId, $pass['tokenId'])` ends a pass early.

## Laravel

In `.env`:

```
GUARDVID_API_KEY=gv_...
GUARDVID_WEBHOOK_SECRET=whsec_...
# Only when it is not the address in APP_URL:
GUARDVID_DOMAINS=https://academy.example.com,https://www.academy.example.com
```

`php artisan vendor:publish --tag=guardvid-config` copies the settings to
`config/guardvid.php`.

**1. Say who may watch**, in `AppServiceProvider::boot()`. Without this rule
nobody gets a pass.

```php
use GuardVid\Laravel\Facades\GuardVid;

GuardVid::whoMayWatch(function ($user, string $videoId, $request) {
    return $user->courses()->whereHas('lessons', fn ($q) => $q->where('video_id', $videoId))->exists();
});
```

Only a real `true` opens the video. You can also return an array, which opens it
and changes the pass: `['viewerName' => $user->phone, 'expiresInMinutes' => 60]`.

**2. Add the route** to `routes/web.php`. Only logged-in users get through it.

```php
Route::guardvidPasses();
```

**3. Show the player** in a Blade page:

```blade
<x-guardvid-player :video="$lesson->video_id" />
```

It takes the student's id, name and email from the login, and the language from
your app. More options: `lang="ar"`, `nonce="..."` for a Content Security Policy,
and `:options="[...]"` for the player's other options.

Everything in this README is also there as `GuardVid::videos()`,
`GuardVid::students()` and so on, or by asking for `GuardVid\Client` in a
constructor.

## Webhooks

GuardVid calls an address of yours when something happens. Make the webhook in the
dashboard, or here:

```php
$webhook = $guardvid->webhooks()->create('https://academy.example.com/guardvid/webhook', ['lesson.completed']);
echo $webhook['secret'];    // shown this one time: save it
```

**Laravel:** add `Route::guardvidWebhook();` to `routes/web.php`. It checks the
signature, leaves out an event that came twice, and fires `VideoReady`,
`VideoFailed`, `LessonCompleted`, `UsageWarning` or `SharingSuspected`, and
`WebhookReceived` for every event:

```php
use GuardVid\Laravel\Events\LessonCompleted;

Event::listen(function (LessonCompleted $completed) {
    $student = $completed->event->student()['viewerId'];
    $video = $completed->event->video()['id'];
});
```

GuardVid waits 10 seconds for an answer. Put slow work in a queue.

**Plain PHP:**

```php
try {
    $event = GuardVid\Webhook::parse(
        file_get_contents('php://input'),            // the body as it came, not decoded
        $_SERVER['HTTP_GUARDVID_SIGNATURE'] ?? '',
        getenv('GUARDVID_WEBHOOK_SECRET')
    );
} catch (GuardVid\Exception\InvalidSignatureException $e) {
    http_response_code(400);
    exit;
}

if ($event->type === GuardVid\Event::LESSON_COMPLETED) {
    // $event->student(), $event->video(), $event->data
}
```

The same event can arrive twice. Remember `$event->id` and skip one you have seen.

## Videos

```php
// Up to 64 MB, in one request.
$video = $guardvid->videos()->upload('/path/lesson.mp4', ['title' => 'Lesson 1']);

// Any size, in parts. A part that breaks is sent again from where it stopped.
$upload = $guardvid->videos()->uploadLarge('/path/lesson.mp4', [
    'title' => 'Lesson 1',
    'onStart' => fn ($id) => file_put_contents('upload.id', $id),
    'onProgress' => fn ($sent, $total) => print(round($sent / $total * 100) . "%\r"),
]);

// Go on with it later, after a crash or a long break.
$guardvid->videos()->uploadLarge('/path/lesson.mp4', ['resume' => file_get_contents('upload.id')]);

// From Google Drive, Dropbox or a file's own address (port 80 or 443).
$import = $guardvid->videos()->import('https://drive.google.com/file/d/...', ['title' => 'Lesson 2']);

// Scripts can wait until students can watch. A website should use the webhook video.ready.
$video = $guardvid->videos()->wait($upload);

// Every video. The next page is loaded when it is needed.
foreach ($guardvid->videos()->all(['search' => 'algebra']) as $video) {
    echo $video['title'], "\n";
}
```

Change a video with `update($id, ['title' => '…'])`. `delete($id)` removes it for
good.

## The rest

| Group | Calls | Permission of the key |
| --- | --- | --- |
| `passes()` | `create`, `stop`, `list` | `videos.stream` |
| `videos()` | `list`, `all`, `get`, `update`, `delete`, `upload`, `uploadLarge`, `import`, `wait` | `videos.read`, `videos.write` |
| `uploads()`, `imports()` | `list`, `get`, `cancel` | `videos.read`, `videos.write` |
| `subtitles()` | `list`, `get`, `set`, `upload`, `delete` | `videos.read`, `videos.write` |
| `chapters()` | `get`, `set` | `videos.read`, `videos.write` |
| `poster()` | `upload`, `fromVideo`, `reset` | `videos.write` |
| `folders()` | `tree`, `get`, `search`, `create`, `update`, `move`, `delete` | `folders.read`, `folders.write` |
| `students()` | `list`, `all`, `progress`, `ofVideo` | `students.read` |
| `devices()` | `list`, `release`, `releaseAll` | `students.read`, `students.write` |
| `webhooks()` | `create`, `list`, `get`, `update`, `delete`, `newSecret`, `test`, `deliveries`, `resend` | `webhooks.write` |

A test key (`gv_test_…`) opens only passes, videos, uploads, imports, subtitles,
chapters, pictures and students, and reading folders, and only for test videos.
Webhooks, devices and changing folders need a live key: a test key gets a
`PermissionException` with the code `API_KEY_MODE`. You can also make the webhook
in the dashboard; events about test videos arrive there with `$event->test` true.

Answers are arrays with the API's own field names. For a route that is not here:
`$guardvid->request('GET', '/some/route', ['query' => [...]])`.

## When something goes wrong

Every exception of this library is a `GuardVid\Exception\GuardVidException`.

```php
use GuardVid\Exception\ApiException;
use GuardVid\Exception\NotFoundException;

try {
    $guardvid->videos()->get($id);
} catch (NotFoundException $e) {
    // no such video
} catch (ApiException $e) {
    $e->getStatus();          // 403
    $e->getErrorCode();       // a stable word, such as AB_VIEWER_REQUIRED
    $e->getCorrelationId();   // give this to support
    $e->getRetryAfter();      // seconds, or null
}
```

| Exception | When |
| --- | --- |
| `AuthenticationException` | 401: the key is wrong or was removed |
| `PlanLimitException` | 402: the plan's limit is reached |
| `PermissionException` | 403: the key has no permission for this |
| `NotFoundException` | 404 |
| `ConflictException` | 409 |
| `ValidationException` | 400, 413, 415, 422: something sent is wrong; see `getErrors()` |
| `RateLimitException` | 429 |
| `ServerException` | 5xx |
| `ConnectionException` | GuardVid could not be reached |
| `UploadInterruptedException` | a large upload stopped; `getUploadId()` is for `resume` |
| `ProcessingFailedException`, `WaitTimeoutException` | from `wait()` |
| `InvalidSignatureException` | from `Webhook::parse()` |

A lost connection, 429 or 5xx is tried three more times, waiting as long as GuardVid
asks, or about 1, 2 and 4 seconds when it is busy (429 or 503). Every POST has an `Idempotency-Key`, so a repeat does not make a second
video. Give your own with `idempotencyKey` when your script itself may run twice.

Two codes need a decision of yours, so they are not tried again:

- `IDEMPOTENCY_DONE` (409): the work was done, but its answer was too long to keep.
  Read the result, for example with `videos()->all(['search' => '…'])`.
- `IDEMPOTENCY_LIMIT` (429): too many keys today. Send `'idempotencyKey' => false`
  to go without one. Such a request is sent only once.

The key is never in a message, in `var_dump()` or in `print_r()`, and redirects
are not followed.

## Options

```php
new GuardVid\Client($key, [
    'timeout' => 30,          // seconds for one request
    'connect_timeout' => 10,
    'upload_timeout' => 600,  // for a request that sends a file or a part
    'retries' => 3,
    'max_retry_wait' => 30,   // never wait longer than this between tries
    'transport' => $mine,     // your own GuardVid\Http\Transport, also good for tests
]);
```

## Tests

```
composer install
composer test
composer stan
```

## Licence

MIT. See `LICENSE`.
