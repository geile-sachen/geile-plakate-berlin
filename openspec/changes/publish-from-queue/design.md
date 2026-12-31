# Design

Relies on ADR-0007 (queue with fixed slots), ADR-0010 (Pixelfed first), ADR-0006 (no AI in captions),
ADR-0011 (location privacy) and ADR-0015 (test-first).

## What is an entry of the queue

The queue is not a table of its own. It is every finished entry that never got a number: a single
poster with `status = 'tagged'` and no `entry_id`, or a series whose motifs are all tagged and none of
which has an `entry_id`. This is the "Fertig" state of the Collection (`POSTER_STATES['done']`), so the
two can never disagree. A poster published by hand leaves the queue because it gets an entry; a
poster taken down keeps its entry and does not come back.

An entry is named by a key: `p<poster id>` or `s<series id>`.

## The owner's choices

Table `queue_choices (item_key, pinned_at, taken_out, updated_at)` keeps only what the owner changed:

- `pinned_at` is the date and time in UTC the entry was put on. It wins over the photo order.
- `taken_out` hides the entry from the dates until the owner puts it back.

A row whose key no longer stands for a queued entry is ignored, and removed when that entry is
published. When two rows pin the same date, the newer pin wins and the older one is cleared
(decision of etarak-36, 2026-12-28: a dragged poster keeps its date).

A pin on a date that has passed without the entry being published (switch off, empty run) counts as
"as early as possible": these entries come first, oldest pin first.

## Dates

Setting `queue_slots` holds a JSON list such as `[{"day":2,"time":"18:30"},{"day":4,"time":"18:30"}]`
(ISO weekdays, Europe/Berlin). `upcoming_slots(DateTimeImmutable $from, int $count)` lists the next
dates in UTC, with summer and winter time handled by PHP's time zone database.

`queue_schedule($now)` returns the entries in order, each with its date:

1. Pins on future dates are placed on those dates.
2. Overdue pins, then the remaining entries by newest photo (`MAX(COALESCE(spotted_on, DATE(created_at)))`
   of the entry, then newest id) fill the free dates in order.

Moving to the top pins the entry to the first date. Dragging onto place *n* pins it to the date of
place *n*. Both go through one POST `/planned/move` with `item` and `slot`.

## Automatic publishing

The cron job calls `run_queue($now)` after its other steps. It works under a database lock
(`GET_LOCK('geileplakate_queue')`), so two runs never overlap:

1. The due date is the latest date ≤ now on today's Berlin date. Without one, or when setting
   `queue_last_slot` already holds it, the run ends.
2. The date is written to `queue_last_slot` before anything is published. A run that stops halfway
   therefore never publishes a second entry for the same date (ADR-0007: never post twice).
3. With automatic publishing off (`queue_enabled` not `1`), the run ends there.
4. The entries are tried in the order of `queue_schedule()` for that date. The first one that
   `publish_poster()` accepts is published. Each refused one is named in an email.
5. Afterwards the emails about the queue are sent (see below), and the published entry is handed to
   the switched-on channels.

## Emails

Sent with `send_mail()` to the owner's address. `queue_mail_sent` remembers the date and kind, so a
run that is repeated does not send twice. Kinds: `low` (two entries left after the date), `empty`
(nothing to publish, the date is skipped), `failed` (an entry could not be published). For the tests,
the constant `APP_MAIL_LOG` names a file that receives the mails instead of `mail()`.

## Caption

`social_caption(array $posterIds, string $address)` builds the text from `poster_public_facts()` in
English, so the website and the post never disagree. Hashtags come from `post_hashtags()`, which reads
`data/hashtags.json` and the confirmed active tags of the motifs. The caption is cut to fit by
leaving out the owner's sentence first; alt texts are cut at 1000 characters.

The link needs the address of the website. The cron job has no request to take it from, so it comes
from the deploy configuration (`site_url`, the GitHub variable `SITE_URL`, the same one the tip email
uses). Without it the caption shows the path only and posting to a network is refused. "Geplant" shows
each caption with the number the entry will get if nothing is published by hand in between.

## Channels

Each network is an adapter with `post(array $entry): array{id, url}` and `delete(string $id)`.
Table `channel_posts (entry_id, channel, state, remote_id, url, tries, last_error, created_at,
posted_at, deleted_at)` records every post, one row per entry and channel. The row is written before
the network is called and carries an Idempotency-Key, so a repeated run does not post twice.

The account is connected with the OAuth code flow: the app registers itself (`POST /api/v1/apps`), shows a
link to `/oauth/authorize` (a link, because the Content-Security-Policy lets no form lead elsewhere), and
exchanges the returned code for the token (`POST /oauth/token`, checked against a random `state`). Server,
client credentials, token, refresh token and expiry are settings (`pixelfed_*`); the cron job renews the
token thirty days before it runs out. `channel_posts` has no foreign key to
`entries`: when two published series are joined, the old entry is removed, and its post must still be
found. A post that waits is tried by every cron run of its day, then given up; the owner gets one email
after an hour of failures. The tests talk to a stand-in server (`tests/Support/fake-pixelfed.php`).

Taking down asks for confirmation when the entry has a post, then marks its rows `delete`. The cron
job and the take-down itself try to delete them; a failure stays marked and is tried again.

Pixelfed is reached through the Mastodon-compatible API: `POST /api/v2/media` per image with its
description, `POST /api/v1/statuses` with `media_ids` and an `Idempotency-Key`, `DELETE
/api/v1/statuses/:id`. Without a connected account the Pixelfed switch cannot be turned on.

## Pages

- `/planned` ("Geplant") in the main menu between Eingang and Sammlung: one row per entry with date,
  thumbnail, name, handle and buttons "Nach oben", a date choice and "Herausnehmen". Below, the
  caption of each entry behind a "Beitragstext" fold. Then "Herausgenommen" with "Wieder einplanen".
  At the top a line saying whether automatic publishing is on, linking to the Kanäle page.
- `/settings/channels` ("Kanäle") in the settings group "Veröffentlichen".
- `public/assets/planned.js` adds dragging with pointer events on a handle (works with finger and
  mouse; `touch-action: none` on the handle so the page does not scroll).

## Migration

`012_queue.sql` adds `queue_choices` and `011_channel_posts.sql` adds `channel_posts`. The queue file was first numbered 010, which PR 84 had already taken for the US spelling; it was renamed before it ever ran on the server.
Settings need no migration: `setting()` falls back to the defaults in the code. Each migration only
adds, and can run again after stopping halfway.
