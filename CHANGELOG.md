# Changelog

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
