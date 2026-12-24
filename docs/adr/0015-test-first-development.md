# 0015. Test-first development, tests gate the deploy

- Status: Accepted
- Date: 2026-12-24
- Decided by: etarak-36

## Context

The specs (ADR-0014) describe the expected behaviour as scenarios in plain language, but only small
pieces of the app were tested automatically. Pages and database work were checked by hand. The deploy
ran on every merge without waiting for the tests, so a broken version could go live.

## Decision

New behaviour is built test-first: each spec scenario becomes an automatic test, the test is seen to
fail, then the code is written until it passes. Tests use PHPUnit and a real MariaDB test database.
The deploy runs all tests first and uploads nothing when one fails.

- A bug fix starts with a test that shows the bug.
- Code that existed before this decision gets tests when it is changed, not all at once.
- What only a person can judge (looks, handling on a phone, quality of AI tags) stays a manual check
  and is marked as such in the tasks.

## Options considered

- **Spec scenarios as tests with PHPUnit and a test database (chosen)**: what is agreed in plain
  language is what gets tested, including pages and database work.
- **Tests for logic only, with the home-made runner**: almost no setup, but pages and the database
  stay untested.
- **Browser tests for everything**: catches the most, but slow and breaks with every design change.
  A few browser tests for the public website can follow once its design has settled.

## Consequences

- PHPUnit is the first Composer dependency. It is needed for testing only and is never uploaded.
- Every deploy takes a little longer because the tests run first.
- The tests need a local MariaDB; `tests/README.md` explains the setup.
- The rules for planning and building are in `openspec/config.yaml`.
