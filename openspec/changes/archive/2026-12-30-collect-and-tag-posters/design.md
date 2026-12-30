# Design

## Context

See proposal.md for motivation and the specs for required behaviour. Current state: a placeholder
home page, a token-protected status page and model test page, a cron heartbeat, and a GitHub Actions
deploy over FTPS. Constraints: PHP 8.6 on shared hosting, no SSH, requests and cron only, 180 s and
256 MB per script, uploads up to 50 MB, GD but no ImageMagick, MariaDB available. Subdomains can only
point inside the web folder, so the app folder sits there; `config/`, `cron/` and `var/` are locked
with `Require all denied`.

## Goals / Non-Goals

**Goals:**
- Small, readable plain PHP that a later contributor can follow; very few dependencies.
- Everything works from a phone browser; added to the home screen as an app (PWA).
- Safe defaults from ADR-0012 in every page.

**Non-Goals:**
- No framework, no JavaScript build step, no background workers.
- No multi-user roles; the data model allows more users later but the UI has one owner.
- No upload while the app is closed or in the background (Safari does not support it). The queue of picked
  photos is kept on the device and goes on whenever a page of the app is open.

## Decisions

### Code layout
`public/` holds only thin entry files and static assets (`index.php` front controller, `app.css`,
`app.js`, `manifest.webmanifest`, icons). Application code lives in `src/` (locked like `config/`), with
one file per area: `db.php`, `auth.php`, `images.php`, `vocabulary.php`, `ai.php`, `location.php`,
`views/`. Routing is a small table in `index.php` (`/inbox`, `/poster/{id}`, `/upload`, `/vocabulary`,
`/settings`, `/login`, `/setup`). Alternative: a micro-framework (Slim): more moving parts and
Composer on a no-SSH host; rejected for now.

### Database and migrations
MariaDB through PDO with prepared statements only. Schema changes are numbered SQL files in
`migrations/`; the app applies missing ones on the first request after a deploy, recorded in a
`migrations` table, under a database lock. Alternative: a token page to run migrations by hand;
rejected because the owner should not need an extra step per deploy.

Main tables: `users`, `login_attempts`, `posters` (status inbox/tagged, dates, place, text fields as
owner version + AI version, file keys), `poster_files` (original and history), `families`, `tags`
(id key like `type.grotesk`, `de`, `en`, `definition`, `retired_at`, `merged_into`), `poster_tags`
(poster, tag, `source` ai/owner, `confirmed`), `ai_runs` (model, prompt version, raw answer, cost,
error, tries), `tag_proposals`, `settings`, `places` (planning areas).

### Private storage
Originals and cleaned copies go to a storage folder set in config. Preferred: a folder in the hosting
home directory outside the web folder; the status page gets a check that PHP can write there. Fallback:
`var/storage` with `Require all denied`. Files get random names; images are served only through
`/file/{key}` after a session check, with `X-Content-Type-Options: nosniff`.

### Images
The browser creates the 2,500 px JPEG and a thumbnail with a canvas before upload (fast on mobile
data, and it handles HEIC on iPhones, which GD cannot read) and sends them with the untouched
original. The server re-encodes every received copy with GD (decode and encode again, which also
drops metadata) and checks size and type. If the browser could not make a copy, the server makes it
from JPEG/PNG/WebP originals. Duplicate detection uses a SHA-256 of the original. Alternative:
server-only resizing; rejected because HEIC is common and GD cannot decode it.

### Upload queue
Picked photos are copied into the browser's IndexedDB and `assets/upload.js` runs on every page of the
private area, so whichever page is open goes on sending. Things to know when changing it:
- Photos are stored as plain bytes: Safari refuses to store files in private windows.
- Before a page is left, its open transactions are aborted. Safari may keep the old page asleep, and an
  unfinished transaction there blocks the next page (seen in WebKitGTK 2.52).
- A photo broken off by leaving the page is sent again. The checksum question before sending
  (`/upload/known`) and a database lock per photo keep it from becoming two posters.
- A Web Lock lets only one tab send; the tabs tell each other about progress.

Alternative: sending from a service worker; rejected because Safari has no background fetch and stops
service workers soon after the page is gone.

### Metadata
Date, GPS and orientation are read in the browser with the small MIT-licensed `exifr` library
(vendored file, no build step), sent as form fields, and cross-checked with PHP's `exif_read_data`
for JPEG originals. Risk noted below about iPhones removing GPS.

### Login
Password hashed with `password_hash` (Argon2id where available). Second factor: TOTP (RFC 6238),
about 40 lines of PHP, no library. Setup shows an `otpauth://` link (opens the authenticator app on
the same phone) and the key as text; no QR library needed. Ten recovery codes, stored hashed. Session
cookie `Secure`, `HttpOnly`, `SameSite=Lax`, rotated on sign-in; CSRF token on every form and POST.
Lockout via `login_attempts`. Alternative: passkeys (WebAuthn): nicer, but much more code to do
safely without a library; can be added later.

### AI suggestions
The prompt is generated from the active vocabulary (same structure as draft 2's `prompt.txt`), so
editing tags changes the prompt; its hash is stored as the prompt version. Requests go through
OpenRouter as in the model test (no JSON mode, low reasoning effort, `data_collection: deny`, lenient
parser). A cron job every 15 minutes works through the waiting posters, 5 requests at a time. It starts
no new ones after 100 s and waits at most 60 s for answers, staying below 180 s. A database lock keeps
runs from overlapping, and a run ends early when a whole group fails, so an outage does not use up
every poster's tries. Near the spending stop, only as many requests start together as the rest covers;
"Suggest now" runs one request inside the page request. The monthly spending stop is checked against
the sum of `ai_runs.cost` before each request. Default model `anthropic/claude-sonnet-5.5`.

### Location
Bundled data: Berlin LOR planning areas (2021 boundaries, about 540) and Ortsteile, from Berlin's open
data portal (LOR: CC BY 3.0 DE, Ortsteile: dl-de/zero-2-0, attribution in the docs), converted once to a compact GeoJSON in
`data/` and loaded into `places` with bounding boxes. Lookup: bounding-box filter in SQL, then
point-in-polygon in PHP. A GitHub Actions job or a one-off script fetches and simplifies the data;
the result is committed.

### Pages and look
Server-rendered HTML with a little vanilla JavaScript for upload progress and tag toggles. Plain,
fast, system fonts, works without JavaScript except for upload. German and English labels with a
switch, following ADR-0009.

## Risks / Trade-offs

- [iPhone may strip GPS when photos are picked in the browser] → test in task group 3 on the owner's
  phone; fall back to setting the Kiez by hand, which is quick with a searchable list.
- [Cron every 15 minutes makes suggestions arrive late] → "Suggest now" button; cron interval can drop
  to 5 minutes if the hosting allows.
- [Storage outside the web folder may not be writable] → fallback folder locked by `.htaccess`, and
  a status-page check that it really answers 403.
- [Migrations on first request could run twice] → database lock (`GET_LOCK`) around migrations.
- [AI cost grows with many photos] → monthly stop setting plus the OpenRouter key limit.
- [Shared hosting PHP timeouts during big uploads] → one photo per request, browser-made copies keep
  requests small.

## Migration Plan

1. Owner creates a MariaDB database and adds `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASSWORD` as
   GitHub secrets (the deploy already passes them into `config.php`), plus a `SETUP_TOKEN`.
2. Deploy; the first request runs the migrations and loads the vocabulary.
3. Owner opens `/setup?token=…` on the phone, sets password and authenticator.
4. Rollback: the previous deploy can be re-run; migrations only add tables and columns.

## Open Questions

- Exact cron interval the hosting accepts below one hour (free-text field), to be tried during setup.
