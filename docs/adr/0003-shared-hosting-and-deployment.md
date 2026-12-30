# 0003. Run on shared PHP hosting, deploy by FTPS from GitHub

- Status: Accepted
- Date: 2026-12-21
- Decided by: etarak-36

## Context

Existing shared webhosting is available. It offers PHP 8, MySQL/MariaDB, cron jobs, the GD image
library (updated 2026-12-24: ImageMagick is not available to PHP), about 50 GB of storage, 256 MB
memory and 180 seconds per script, and daily backups. It has **no SSH access**. Shared hosting runs
PHP on request and runs timed jobs, but cannot keep a program running permanently.

## Decision

The app runs on this shared hosting. Every part is either a page that is requested or a short job started by
cron. Code is deployed from GitHub to the server by encrypted FTP (FTPS), automated with GitHub
Actions, using a dedicated FTP user.

## Options considered

- **Existing shared hosting (chosen)**: already available, covers every need of the plan.
- **Small VPS**: no limits and could later run our own Pixelfed, but we
  would be responsible for its updates and security. Fallback if shared hosting blocks something.

## Consequences

- No background workers, queues or long-running processes. Long work is split into short cron runs
  that finish well within 180 seconds.
- No Composer or build step on the server: dependencies are installed in GitHub Actions and uploaded.
- 50 GB holds roughly 10,000 posters including originals (estimate, about 5 MB per poster).
- The hosting test on 2026-12-21 confirmed the PHP version, cron, raised upload limits, FTPS deployment
  and outbound HTTPS calls to OpenRouter and Pixelfed.
- The deploy also removes files that are no longer in the project, but only inside the app's code
  folders (updated 2026-12-24). Photos, settings and the database are out of its reach.
- The deploy uploads migrations and seed data before the code, and the next request applies them
  (updated 2026-12-30). New code thus never meets the old database. For the seconds in between, old
  code runs on the new database, so a migration only adds: a column or table that code no longer
  needs is removed in a later deploy.
- If cron proves unreliable, an outside timer service can call a secret URL instead.
