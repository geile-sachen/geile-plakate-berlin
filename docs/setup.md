# Setting up the app

Steps for whoever runs the app on their own shared hosting (see ADR-0003 for what the hosting must offer).

## 0. Hosting and deploy

1. In the hosting control panel, create an FTP user limited to one folder for this project, for example
   `/geileplakate/`. Log in once with this user and create a text file named
   `.geileplakate-deploy-target` in that folder, containing only `geile-plakate-berlin`. The deploy
   refuses to upload anywhere this file is missing, so a wrong login cannot write into the wrong place.
2. Point a (sub)domain at the `public/` folder inside it and set its PHP version to 8.3 or newer. Only
   `public/` may be reachable from the web; the other folders sit next to it and are locked.
3. In GitHub, under Settings > Secrets and variables > Actions, add the secrets `FTP_SERVER`,
   `FTP_USERNAME`, `FTP_PASSWORD`, `FTP_SERVER_DIR` (the target folder as the FTP user sees it, ending in
   `/`; `./` when the user is locked to the project folder) and `CHECK_TOKEN` (a long random string, at
   least 24 characters). `OPENROUTER_API_KEY` is optional; without it there are no AI suggestions.
4. Start the deploy under Actions > Deploy > Run workflow. From then on it runs on every change to `main`.
5. Open the status page, `https://<your domain>/check.php?token=<CHECK_TOKEN>`. Green is fine, yellow
   needs a look, red stops the app from working. Upload limits can usually be raised in the control
   panel's PHP settings.
6. In the control panel, add a cron job every 15 minutes that runs `cron/heartbeat.php` with PHP. The
   status page shows the full path of the script and, after 15 minutes, when it last ran.

**While a deploy runs**, the app stays usable. Only changed files are uploaded, and each one replaces
the old version in one step once it is complete. A deploy started by hand uploads all files again.

**Which version is running?** "More" in the app shows the number of the pull request merged last and the
time of the deploy. It changes only once a deploy is complete; "Reload" above it fetches the page again.

**What the deploy deletes.** Files that are no longer in the project are removed from `public/`, `src/`,
`cron/`, `migrations/` and `data/` on the server. Do not keep files of your own in these folders. Hidden
files (names starting with a dot) and everything outside these folders stay, including `var/` and the
private storage folder.

## 1. Database

1. In the hosting panel, create an empty MariaDB/MySQL database and a user for it.
2. Add these secrets in GitHub (organisation secrets limited to this repository, like the FTP ones):
   - `DB_HOST` (often `localhost`; the panel shows it)
   - `DB_NAME`
   - `DB_USER`
   - `DB_PASSWORD`
3. Run the Deploy workflow (Actions > Deploy > Run workflow) or merge any change.
4. Open the start page once. It creates the tables. The status page (`check.php`) then shows
   "Schema migrations applied" in green.

## 2. Setup token

Add a secret `SETUP_TOKEN`: a long random string (at least 24 characters), like `CHECK_TOKEN`.
It protects the first-time setup page, where the owner account is created. The page closes itself
once the account exists.

## 3. Private storage folder (recommended)

Original photos contain the exact GPS position and must never be reachable from the web.

1. Open the status page. The row "Home folder usable for STORAGE_DIR" suggests a folder in the
   hosting home folder, outside every web folder, and says whether PHP can write there.
2. If it says yes, add that path as the secret `STORAGE_DIR` and deploy again.
3. The row "Private storage folder" turns green.

Without `STORAGE_DIR` the app uses `var/storage` inside the app folder, which is locked by
`.htaccess`. That works, but a folder outside the web folders is safer.

## How updates reach the database

New database changes are numbered files in `migrations/`. A deploy uploads them before the code,
and the first page request after that applies the missing ones and records them, so no manual step
is needed and no page meets a database that is not ready yet.

## 4. Create your account

1. Install an authenticator app on your phone if you have none (for example the one built into
   your password manager, or any app that supports "TOTP").
2. On the phone, open `https://<your domain>/setup?token=<SETUP_TOKEN>`.
3. Enter your email and a password of at least 12 characters.
4. Tap **Open in authenticator app** (or type the key into the app by hand) and enter the
   six-digit code the app shows.
5. Save the ten recovery codes in your password manager. Each works once instead of an app code,
   for example when the phone is lost. They are shown only once.
6. Sign in at `/login`. The setup page now answers "Not found".

After 5 failed sign-in attempts within 15 minutes, that visitor is blocked for 15 minutes and you get
an email, at most once a day. After 100 failures from everyone together, sign-in is blocked for all.

Under **Settings > Account** you can change the password, connect a new authenticator app (for example on a new
phone), create new recovery codes and sign out other devices.

## 5. Upload photos

- Open `/upload` (or the **+** in the menu), pick several photos at once on the phone, or drag
  them onto the page on a computer. Each photo shows its progress; failed ones have a
  **Retry** button. A photo that was uploaded before is reported, not added again.
- You can open other pages of the app during an upload; the bar at the top shows the total progress.
  Closing the app, switching to another app on the phone or losing the connection pauses the upload.
  It goes on when the app is open again in the same browser.
- On the phone, add the page to the home screen (Share > Add to Home Screen) to use it like an app.
- The original file is stored privately and unchanged. Only cleaned copies (at most 2,500 px,
  no metadata) are shown in the app or sent to the AI.
- Date and GPS are read from the photo when present. An iPhone keeps the GPS of HEIC photos picked in
  the browser (checked on 2026-12-21).
- **iPhone shortcut** (link on the upload page and in the settings): sends photos to the Inbox straight from
  the share menu of the Photos app. The page creates the upload key and explains how to build the shortcut.
  The key can only upload photos. If the phone is lost, block the key there.

## 6. Tagging

- New photos get AI suggestions from the existing cron job (the same one that writes the
  heartbeat), usually within 15 minutes. After a large upload it can take a few runs; each poster says
  how many are ahead of it, or why nothing is coming. **Suggest now** on a poster asks immediately.
- On a poster, AI suggestions start ticked and are marked **AI**. Untick what does not fit, tap
  what is missing, correct the texts, then **Done, next**. An unfinished poster opens one step at a time; **Looks right, next**
  saves each step, and a tick shows that it is saved. The poster moves to the Collection and the next
  Inbox poster opens. **Save** keeps it in the Inbox. **Continue tagging** in the Inbox opens the next poster.
- **Collection**: all finished posters. Each is done, online or offline (taken down). Choose a state, search for
  a title, number, Kiez, designer or words on the poster, or filter by tags. A poster opens with its facts;
  **Edit** opens the form, and rare actions are under **More actions**.
- **Observations**: a few notes by the AI on what is striking about the design. They are never published. Below them you can write
  one sentence about the poster, in German and English; it is shown to visitors.
- **Design** and **Clients**: names appear as chips; untick one to remove it, add one with the **+** button. Known names are
  offered while typing. A client the AI read is marked **AI** until **Done, next**.
- **More > Taxonomy > Design** and **Clients**: change a name on all its posters, add up to five links, and see its posters.
- **Date photographed**: filled from the photo. If the photo has no date, the field is empty; enter
  the date if you know it. An upload date is never published.
- **Inbox > Make a series**: select posters whose motifs belong together, such as one campaign, and link
  them. Then tag each motif; after **Done, next** the next motif of the same series opens. The Collection shows
  the series as one entry with its progress.
- **Series** on a poster or in the Collection: **Add** a motif, **Move forward** changes the order, **Remove** takes it out. The website will show a series as one
  entry to browse through.
  Motifs that lack them take over the occasion, designers, venue and client from each other.
- **More > Taxonomy > Vocabulary**: all families and tags with both names and how often they are used. Tap a tag to
  rename it, change its definition, retire it, or merge it into another tag.
- **Vocabulary > Visible on the website**: the tag groups visitors will see. Hidden groups stay on
  the posters.
- **Proposals**: new tag ideas from the AI, with the number of posters. Accept one as a new tag,
  map it to an existing tag, or reject it.
- **Settings**: AI on/off, the model (an OpenRouter id) and a monthly spending stop (default
  5 US dollars). If a model disappears, you get one email and no further requests are sent until
  you choose another model.

## 7. Publishing

The public website lives at `/de/` and `/en/`. The look is preliminary until the launch design.

- A poster marked as done has a **Publish …** button. It opens a page with everything visitors will
  see and a list of what is missing. **Publish** gives the poster its permanent number.
  Single posters and series share one count, so a series has one number, such as 50. Its motifs have fixed
  numbers within it (50/1, 50/2 …) that do not change when the order changes.
- A series is published and taken down as a whole, on its page. All its motifs must be done first. A motif
  added later is published by pressing **Publish series** again and gets the next motif number. **Take offline**
  hides a single motif; **Back online** shows it again.
- When a published series changes, old addresses lead to the new ones: a motif taken out gets a number of its
  own, two published series joined keep the older number, and two published posters linked become a new series.
- Later corrections to texts, tags, designers, date or image apply at once. There is no need to
  publish again.
- **Take down** hides a poster from visitors. It keeps its number, also when it is published again.
- **Settings > Website** decides who sees it: **Hidden** (visitors see a placeholder, you see the site with a
  "Hidden" mark), **Beta** (anyone with the address, marked beta, search engines asked to stay away) or
  **Officially launched**. Beta and launch need all four legal texts first. Switching back to hidden deletes nothing.
- The same page holds the four legal texts in German and English and the **address for tips**. They are
  stored only in the database, never in the public code. With an address, posters without a designer get a
  link that opens an email naming the poster and its address. Without one, there is no link.
- The address in that email comes from the repository **variable** `SITE_URL` (Settings > Secrets and
  variables > Actions > Variables), for example `https://example.org`, without a slash at the end. It is
  written into the config at deploy, so a request can never put another address there. Without it, the
  email names only the path (`/de/12`).
- Images for visitors come from `/media/…`: only the website copies of public posters. Originals and GPS never
  leave the private area. Browsers may keep an image for a day after a take-down.

### Planned (the queue)

- **Geplant** in the menu lists every finished poster and series that is not online yet, with its date.
  Newest photo first. **Verschieben** opens **Nach oben**, **Herausnehmen** and a choice of dates; an entry
  put on a date keeps it while newer posters arrange around it. Entries taken out wait under **Herausgenommen**.
- **Settings > Kanäle** holds the switch **Automatisch veröffentlichen** and the dates (days and one time,
  Berlin time; Tuesday and Thursday at 18:30 at the start). While the switch is off, nothing is published.
- With the switch on, the cron job publishes the entry of each date, the same way as **Publish** does. It runs
  every 15 minutes, so a poster appears up to 15 minutes after its date. A missed date is caught up the same
  day. You get an email when two entries are left, when a date passes with an empty queue, and when an entry
  could not be published (the next one goes out instead).
- Under each entry, **Beitragstext** shows the Pixelfed caption the app will use, with the number the entry
  will get. It is built from the checked fields and `data/hashtags.json`; no AI writes it.
- **Settings > Kanäle > Pixelfed verbinden** connects the account: enter the server, follow the link, allow the access
  there. Do it in the browser where you are signed in to the app, not in the home screen app of a phone, so that the
  way back finds your session.
- **Settings > Kanäle > Pixelfed** can only be switched on once an account is connected and the GitHub
  variable `SITE_URL` holds the https address of the website. Then each date also posts to Pixelfed; a post
  that fails is tried again until midnight, and you get an email after an hour. **Take down** then asks to
  delete the Pixelfed post as well, because its likes and replies are lost.

## 8. Backup and restore

**Settings > Backup** offers the database as one file and the photos as one ZIP file per month of
upload. Keep both in a second place. Earlier months need saving only once. If the last database
download is more than a month old, you get an email. The files hold exact positions and original
photos, so keep them private. Sign-in data is left out.

To restore:

1. Import the `.sql.gz` file into the database, for example with phpMyAdmin. It replaces what is there.
2. Unpack all photo ZIP files into the storage folder (`STORAGE_DIR`). The folders inside fit as they are.
3. Create the account again as in section 4, with `/setup?token=<SETUP_TOKEN>`.

## 9. Place data (Kiez)

The Kiez is worked out on the server from Berlin's official open data, without any outside
service. The data file is made once by a workflow:

1. GitHub: **Actions > Update place data > Run workflow**.
2. It downloads the 542 LOR planning areas (2021) and the Ortsteile, simplifies them and pushes
   a branch `data/berlin-places-<number>`.
3. Open a pull request from that branch (GitHub shows a banner) and merge it.

After the next deploy, the app loads the areas and fills in the Kiez for every poster with a
position. Sources: Amt für Statistik Berlin-Brandenburg, LOR (01.01.2021), CC BY 3.0 DE;
Geoportal Berlin, ALKIS Ortsteile, dl-de/zero-2-0. The public website will credit them.
