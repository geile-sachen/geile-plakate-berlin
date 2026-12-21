# 0002. Build a small custom PHP app

- Status: Accepted
- Date: 2026-12-21
- Decided by: etarak-36

## Context

The heart of the project is one workflow: photo in, tags with AI help, queue, timed publishing to the
website and to social networks. It has to work from a phone and from a computer, for one user.

## Decision

Build one small custom web application in PHP with a MySQL/MariaDB database. It covers upload,
tagging, the queue, publishing and the public website.

## Options considered

- **Small custom app (chosen)**: fits the workflow exactly, fast tagging on a phone, full freedom for
  the website design, no plugins to keep updated.
- **WordPress plus plugins**: large ecosystem, but no real queue, clunky bulk tagging on a phone,
  AI tagging needs a custom plugin anyway, and plugins need constant security updates.
- **No-code services** (Airtable or Notion plus Zapier or Make plus a site builder): monthly fees,
  data spread over several US services, fragile chains of automations.
- **Static site plus Git**: robust and free, but uploading and tagging from a phone needs an extra tool.

## Consequences

- Changes need a developer or AI help. To limit that dependency the code stays plain: common PHP,
  few libraries, no exotic tools, and clear documentation.
- PHP and MySQL run on the existing hosting (ADR-0003).
