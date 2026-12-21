# 0003. Run on shared PHP hosting, deploy by FTPS from GitHub

- Status: Accepted (outbound HTTP still to be verified)
- Date: 2026-12-21
- Decided by: etarak-36

## Context

Existing shared webhosting is available. It offers PHP 8, MySQL/MariaDB, cron jobs, ImageMagick,
about 50 GB of storage, 256 MB memory and 180 seconds per script, and daily backups.
It has **no SSH access**. Shared hosting runs PHP on request and
runs timed jobs, but cannot keep a program running permanently.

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
- Phase 0 hosting test must confirm: PHP version, cron, upload limits, FTPS deployment, and that
  scripts may make outbound HTTPS calls (OpenRouter, Pixelfed). If outbound calls are blocked, this
  ADR is revisited.
- If cron proves unreliable, an outside timer service can call a secret URL instead.
