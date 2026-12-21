# 0001. Record architecture decisions

- Status: Accepted
- Date: 2026-12-21
- Decided by: etarak-36

## Context

Most code will be written with AI help, and the people reviewing it are not all programmers.
Without a written record, the reasons behind a choice get lost, and a later developer (human or AI)
may undo a decision without knowing why it was made.

## Decision

Every decision that shapes the architecture, the hosting, the data model, privacy or security is
recorded as an architecture decision record (ADR) in `docs/adr/`, in plain language that a
non-programmer can review.

## Consequences

- A pull request that changes such a decision includes a new or updated ADR.
- ADRs say *why*. Detailed behaviour lives in OpenSpec specs (ADR-0014).
