# Architecture decision records

This folder records the important decisions behind geileplakate.berlin, one file per decision.
Each record says what was decided, why, and what follows from it, so that anyone who picks up
the code later understands the reasons and not only the result.

Format: a short variant of [MADR](https://adr.github.io/madr/). Copy `template.md` for a new record
and give it the next free number. A record is never deleted. Small corrections go into the record
itself with a date, for example "(updated 2026-12-24: ...)". When a decision is reversed, write a new
record and set the old one's status to "Superseded by ADR-NNNN".

The first records (0002 to 0014) were written from the architecture plan agreed on
21 December 2026.

| No. | Decision | Status |
| --- | --- | --- |
| [0001](0001-record-architecture-decisions.md) | Record architecture decisions | Accepted |
| [0002](0002-custom-php-app.md) | Build a small custom PHP app | Accepted |
| [0003](0003-shared-hosting-and-deployment.md) | Run on shared PHP hosting, deploy by FTPS from GitHub | Accepted |
| [0004](0004-pwa-upload-and-image-handling.md) | Upload through a PWA, keep originals, edit images outside the app | Accepted |
| [0005](0005-controlled-bilingual-vocabulary.md) | Controlled bilingual tag vocabulary | Accepted |
| [0006](0006-ai-tag-suggestions-via-openrouter.md) | AI tag suggestions through OpenRouter | Accepted (model chosen 2026-12-21) |
| [0007](0007-queue-with-fixed-slots.md) | Publishing queue with fixed slots, run by cron | Accepted |
| [0008](0008-website-is-the-original.md) | The app serves the website, the website is the original (POSSE) | Accepted |
| [0009](0009-bilingual-content.md) | Website in German and English, social posts in English | Accepted |
| [0010](0010-pixelfed-first.md) | Publish to Pixelfed first, other networks later | Accepted |
| [0011](0011-location-privacy.md) | Publish location at Kiez level, keep GPS private | Accepted |
| [0012](0012-security-baseline.md) | Security baseline | Accepted |
| [0013](0013-open-source-agpl.md) | Public code under AGPL-3.0 | Accepted |
| [0014](0014-spec-driven-development-with-openspec.md) | Spec-driven development with OpenSpec | Accepted |
| [0015](0015-test-first-development.md) | Test-first development, tests gate the deploy | Accepted |
