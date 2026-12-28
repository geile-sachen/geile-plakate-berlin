# geileplakate.berlin

A small web app for collecting photos of posters seen on the streets of Berlin. It is made for one
person with a phone: take a photo, upload it, check the suggested tags, publish.

**Status:** collecting and tagging works. The public website is next, then posting to
[Pixelfed](https://pixelfed.org).

## What it does

- Uploads photos from the phone or computer. Originals stay private; the copies it shows carry no GPS
  or other metadata.
- Takes photos from the iPhone's share menu too, through a shortcut with its own key.
- Suggests tags for graphic design features and reads the poster text with an AI model. A person checks
  everything, and can add one sentence about the poster.
- Credits designers and organisers, each with one entry and links for all their posters.
- Links motifs that belong together to a series, which is published as one.
- Keeps finished posters in a searchable collection.
- Works out the Kiez from the photo's position, using Berlin's open data. The exact position is never
  published.

## How it is built

Plain PHP 8.3 or newer and MariaDB, without a framework, so it runs on ordinary shared hosting. Every
change to `main` is tested and then uploaded.

| Folder | Content |
| --- | --- |
| `public/` | The only folder reachable from the web |
| `src/` | The app |
| `migrations/`, `data/` | Database changes, tag vocabulary, Berlin place data |
| `tests/` | Automatic tests, see [tests/README.md](tests/README.md) |
| `docs/adr/` | Why things are the way they are |
| `openspec/` | What the app does and what is planned |

To run your own, follow [docs/setup.md](docs/setup.md). To work on the code, start with
[tests/README.md](tests/README.md).

## Licence and sources

Code: [AGPL-3.0](LICENSE). Place data: Amt für Statistik Berlin-Brandenburg, LOR (01.01.2021),
[CC BY 3.0 DE](https://creativecommons.org/licenses/by/3.0/de/), simplified; Geoportal Berlin, ALKIS Ortsteile,
[dl-de/zero-2-0](https://www.govdata.de/dl-de/zero-2-0). Metadata reading: [exifr](https://github.com/MikeKovarik/exifr), MIT.
