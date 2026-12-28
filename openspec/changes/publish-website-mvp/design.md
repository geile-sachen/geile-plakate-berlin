# Design

## Context

See proposal.md for motivation. The app is plain PHP with a route table in `public/index.php`, helpers
in `src/`, numbered migrations, and private files served through PHP. `posters.status` is `inbox` or
`tagged`; there is no notion of public content and no designer record. `lang()` reads a cookie, which
suits the private area but not public addresses. GD is available, ImageMagick is not.

## Goals / Non-Goals

**Goals:**
- Public code can only reach public data, by construction.
- Addresses that never need to change.
- The look can be replaced later without touching queries or routes.

**Non-Goals:**
- No template engine, JavaScript framework or build step.
- No page cache yet; indexed queries and browser caching are enough for the expected traffic.
- No renaming of "poster" in code or tables. For later reuse with other collections it is enough that
  the site name, interface texts and place data each live in one place.

## Decisions

### Publication state in its own columns
Add to `posters`: `public_no` (unique, nullable), `published_at` (first publication, UTC) and `is_public`.
`status` stays `tagged`, so the existing lists keep working, and the later queue only needs to call the
same `publish_poster()`. Saving a published poster again does not change these columns.
Alternative: a `published` value in `status`; rejected because a taken-down poster would lose the
difference between "reviewed" and "was public".

`public_no` comes from a counter row in `settings`, locked with `SELECT … FOR UPDATE` inside the publish
transaction. `MAX(public_no) + 1` would reuse a number after a deletion. Deleting a poster removes it
completely, so its old address answers 404; a poster that was taken down answers 410.

### Public texts are the owner's version
A new AI run must never change a public page. The repairs that come before this change store all texts as the
owner's version when a poster is marked done, and only such posters can be published. So no special case is
needed here: public code reads only the owner columns and `poster_tags.confirmed = 1`, never `ai_runs`. A
test covers the scenario from this side too.

### One module for public queries
`src/public.php` holds all queries for visitors. Each starts from the same condition
(`is_public = 1`) and selects named columns only; GPS columns are never selected. A test checks the
rendered pages of a poster with known GPS, an unconfirmed tag and an AI text.

### Addresses
| Page | German | English |
| --- | --- | --- |
| Stream | `/de/` | `/en/` |
| Poster | `/de/{number}` | `/en/{number}` |
| Tag | `/de/tag/{tag_key}` | `/en/tag/{tag_key}` |
| Kiez | `/de/kiez/{LOR code}` | `/en/kiez/{LOR code}` |
| Ortsteil | `/de/stadtteil/{name}` | `/en/district/{name}` |
| Designer (reserved) | `/de/gestaltung/{id}-{name}` | `/en/design/{id}-{name}` |
| Organizer (reserved) | `/de/veranstalter/{id}-{name}` | `/en/organizer/{id}-{name}` |
| About (reserved) | `/de/ueber` | `/en/about` |
| Feed (reserved) | `/de/feed` | `/en/feed` |
| Legal | `/de/impressum`, `/de/datenschutz` | `/en/imprint`, `/en/privacy` |

`{number}` is the running `public_no`; the title is not part of the address. Older pages of the stream and of
lists use `?before={number}`. Names are written in small letters with hyphens and `ae`, `oe`, `ue`, `ss`.
Reserved addresses are not built in this change; nothing else may use them. For designers and organizers the
number decides and the name only makes the address readable: after a rename, or with a wrong or missing name,
the address redirects permanently to the current one.

A series has no address of its own, because its internal id changes when two series are joined. Each motif
keeps its page, and lists link a series to the page of its first matching motif.

The beta already runs on the final domain. From the start of the beta an address never stops working without
an answer: merged tags redirect to the new tag, and retired tags and posters taken down answer "gone". Before
the beta, retired and merged tags are deleted, so nothing has to redirect at the start. If Berlin changes its
LOR codes, a list from old to new codes is added then.

Numbers, tag keys and LOR codes stay stable when names change; Kiez names are not unique
("Schloßstraße" exists twice). Paging by `public_no` avoids skipped or repeated posters when something is
published in between; order is `published_at DESC, public_no DESC`, which is the same order because both
are set once, at first publication. The language is taken from the address, so `lang()` gets an explicit
override and public pages set no cookie. The bare address redirects by `Accept-Language` with a temporary
redirect and `Vary: Accept-Language`. Pages carry `canonical` and `hreflang` links.

### Web images
New file kinds `web_s` (long edge 900 px) and `web_l` (1,800 px), made with GD from the 2,500 px copy when
a poster is published, and again when its image is replaced while it has a `public_no`. JPEG quality 85 like the other copies;
`srcset` picks the size, and width and height from `poster_files` reserve the space. They are served by
`/media/{storage_key}`, which checks that the poster is public (or the owner is signed in) and that the
file was not replaced. Responses may be cached for one day: long enough to be fast, short enough for a
take-down. Alternative: copying files into `public/`; rejected because take-down and replacement would
depend on deleting files reliably.

### Designers
Tables `designers` (name, url) and `poster_designers` (poster, designer, sort). The review screen gets
one name field per designer with a `datalist` of known names; an unknown name creates a record. Names are
compared without regard to capital letters but with regard to accents, in PHP, because the database would
treat "Müller" and "Muller" as the same. A record that loses its last poster and has no link is removed, so
typing errors do not pile up in the list. A small page edits
name and link. Links are checked to be http(s) and rendered with `rel="noopener"`. A fediverse account
for mentions is added with social posting.

A poster without a designer gets a link for tips on its page. It is an ordinary email link with the poster's
number and address filled in, so it needs no form, no spam protection and no storage of visitors' data. The
contact address is a setting and never part of the code. Alternative: a small form (name or link of the
designer, optional contact) that puts a note on the poster in the private app; possible later if many tips
arrive. It needs spam protection and a paragraph in the privacy text. Captions on social networks end with
"Designer unknown, tips welcome:" and the address of the poster's page, so this link must exist before the first
such caption is posted.

### Series
Table `series` (id, created_at) and the columns `posters.series_id` and `posters.series_sort`, in a new
migration. A poster is in one series at most. A series has no title, tags or number of its own, so there is
nothing more to write and nothing that can contradict its motifs. A series left with one poster is removed.

Lists show entries: a poster without a series, or a series. An entry counts as published when its newest
public motif was, so its place is the highest `public_no` in it and paging by number keeps working. A motif
that is not public never appears, and a series with one public motif looks like a single poster.

The owner works in three steps: define the series, tag every motif, publish the series. So publishing works on
the entry: all motifs in one transaction, or none. An unfinished motif blocks its series; the owner can take it
out of the series instead. Alternative: publishing the finished motifs and adding the rest later; rejected by
the owner. A motif found after publishing can still be added. Until it is done, the others stay public.
To hide a single motif, the owner takes it out of the series and then takes it down.

Occasion, designers, venue and organiser belong to the campaign. They are copied to motifs that lack them, when
posters are linked and when a motif is marked done for the first time, and are ordinary values from then on.
Alternative: storing them once on the series; rejected because a motif can differ, and because every page and
list would have to look in two places. Dates are not copied: motifs of one campaign often announce different days.

The page of a motif is complete by itself, with ordinary links to the previous and next motif. A small
script turns these into a slideshow that can be swiped, using the browser's own scroll snapping. Only the
first image of a series loads at once. Captions can later use the same order for a post with several images.
Alternative: one record with several images; rejected because motifs differ in tags, place, date and
sometimes designer, and each needs an address that can be shared.

The former tag "Serie" (several copies side by side in one photo) was unrelated. It was retired with the
vocabulary of 2026-12-27.

### Visible tag families
`families.is_public`, set to 1 at the start for `occasion`, `typography` and `imagery`: by the
migration in an existing database, by the vocabulary seed when it adds a family to a new one. The seed
never changes the column of a family that exists, so the owner's choice survives updates.

### Date photographed
Shown in full, and only when `spotted_source` is `photo` or `owner`. The review screen gets a date field;
entering a date sets the source to `owner`. While only the upload date is known the field stays empty and the
upload date is shown beside it, so saving the form for another reason cannot confirm it by accident.

### Legal texts and launch switch
Settings `site_state` (`hidden` by default, `beta`, `live`) and the four texts for imprint and privacy. Texts are plain text with
paragraphs and automatic links, escaped on output. All public routes, including `/media/`, go through one
gate that shows the placeholder while the site is `hidden`, unless the owner is signed in. The answer for a hidden
site is the same for existing and missing posters. `noindex` is sent while hidden and in the beta.

The switch is built together with the public pages, not before. Otherwise it could be switched on while
there is nothing to see, and the site would go live unnoticed with a later deploy.

The site does not start with a stock of posters. A beta of at least ten weeks fills the website and the social
network together, one entry per slot, two slots a week (ADR-0007), so about 20 entries. The official start comes
after that, when the owner decides. Posts link to poster pages from the first day and those links cannot be
changed later. So the final domain, the legal texts and the queue must be ready before the beta, not only
before the official start.

### Shared facts for captions
`poster_public_facts($poster, $lang)` returns title, designers, place, date, tags and address as data. The
poster page renders it now; social captions will render the same data later, so both always agree.

### Source credit for the place data
The Kiez areas are CC BY 3.0 DE and need a visible credit: Amt für Statistik Berlin-Brandenburg, LOR
(01.01.2021), with links to the licence and a note that the areas were simplified. It stands below the owner's
text on the imprint page as part of the app, so editing the imprint cannot remove it.

### Look
Templates in `src/pages/public_pages.php` and a separate `public/assets/site.css`. The beta
runs on the functions of this change with a preliminary design: the plain structure of the functional mock-up,
readable type and spacing. The launch design is developed separately, from the owner's references and with real
posters, and goes live by the official start. It replaces templates and `site.css` only; addresses, queries and
published posts stay as they are. Further functions for the official start are decided during the beta. Fonts are
system fonts or files served by the site itself.

## Risks / Trade-offs

- [Private data on a public page] → one query module, named columns, and the leak test above.
- [Images served by PHP are slower than static files] → small sizes and browser caching; revisit if
  traffic grows.
- [Many Kieze hold a single poster] → Ortsteil as a second, coarser level.
- [Official LOR names can be unfamiliar] → start with them; display names can be added later without
  changing addresses, because addresses use the code.
- [Web copies fail to be made] → publishing is refused with a message; nothing is half public.

## Migration Plan

1. Migration `003` adds columns and tables only; existing data stays valid. (`002` belongs to the repairs that
   come first.) It can be run again safely after stopping halfway.
2. Deploy with the site hidden. The owner publishes test posters and tries the site while signed in.
3. Before the beta: retired and merged tags are deleted, tag keys and texts use US English, the final domain works, the legal texts are entered, test posters are taken down, and the
   queue runs. The owner then switches the site to beta.
4. After at least ten weeks the owner switches it to live.
5. Rollback: hide the site, or re-run the previous deploy; the added columns are ignored by it.

## Open Questions

- Which tag families are visible after the mock-ups; the owner can change this in the app at any time.
