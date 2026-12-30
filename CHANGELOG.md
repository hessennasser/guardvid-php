# Changelog

## 1.1.0 (2026-12-30)

- **Update for this**: GuardVid no longer plays protected videos in the player of
  1.0.0. The player now comes from an address that always gives the newest
  version 3. If you published `config/guardvid.php`, set `player_url` there to
  `https://guardvid.com/player/v3/guardvideo-player.min.js`.
- `base_url` must start with `https://`, or anyone on the way could read your API
  key. `http://` is accepted for `localhost`, `127.0.0.1` and `[::1]` only.
- Choose the qualities of a new video, to use less storage and have it ready
  sooner: `'qualities' => [720, 480]` in `upload()`, `uploadLarge()` and
  `import()`. `contentType` (`mixed`, `screen` or `camera`) says there what the
  lesson shows. Without them nothing changes.
- One setting for a whole course: `folders()->settings()` and
  `updateSettings()` set the websites, pass length, viewing rules, and the
  qualities and protection of new videos for a folder.
- The speeds the player offers: `'playbackSpeeds' => [1, 1.25, 1.5]` in
  `folders()->updateSettings()`, for every video of a course. Needs player 3.29.0.
- Keys for one course only: `folders()->createKey()`, `keys()` and
  `deleteKey()`, for a website or a developer who should reach nothing else.
- Spaces, for a platform with many teachers or websites: `$guardvid->spaces()`
  gives each one a part of your account with its own videos, limits and keys,
  and shows what each one used. `$guardvid->inSpace('teacher-4182')` is a client
  that works in that part only.
- Moving a whole library from another platform: `$guardvid->moves()` reads a list
  of links, or one of the other platforms that `sources()` names, says what it
  needs, and moves all of it or one course at a time. `find()` gives the new id of
  a video by its old one.
- `$guardvid->usage()` says what was stored and streamed, and what it cost: for
  the account, by day and by website, and for each video.
- `$guardvid->statistics()` says how lessons are watched, for the account, one
  course, one website or one space, and between any two days. `findings()` says
  what needs you: lessons that keep loading, videos nobody watches, students who
  stopped coming.
- `folders()->tree(null, false)` reads the folders without their videos, which is
  much quicker for a large library.
- The description of `folders()->delete()` was wrong. It said that the videos
  move to the folder above; GuardVid deletes them for good, with the folders inside.
- Live lessons, for accounts whose plan has them: `$guardvid->liveLessons()`
  makes, lists, changes, ends and deletes lessons, makes a new stream key, and
  makes, lists and stops the passes of students.
- Laravel: `Route::guardvidLivePasses()` gives live passes by the rule of
  `GuardVid::whoMayWatchLive()`, and `<x-guardvid-player ... live />` shows the
  player in live mode. `live_pass_minutes` in the config says how long a live
  pass lasts.
- `player_integrity` in the config: the hash of a player you pin or serve
  yourself, so the browser runs the file only if it has that hash. Null with the
  address above, whose file is updated.

## 1.0.0

First version.

- `GuardVid\Client`: viewing passes, videos, uploads in one request, in parts and
  from a link, subtitles, chapters, pictures, folders, students, devices and
  webhooks.
- Safe repeats: every POST has an `Idempotency-Key`, and a lost connection, 429
  or 5xx is tried again.
- One exception class for each kind of error.
- `GuardVid\Webhook::parse()` checks the signature of a webhook.
- Laravel 9 to 12: configuration, facade, `<x-guardvid-player>`, a route that
  gives passes by your own rule, and a webhook route that fires events.
