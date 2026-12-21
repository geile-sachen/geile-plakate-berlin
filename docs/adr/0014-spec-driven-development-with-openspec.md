# 0014. Spec-driven development with OpenSpec

- Status: Accepted
- Date: 2026-12-21
- Decided by: etarak-36

## Context

Decisions are made by people who do not all read code. Every change needs a plain-language
description that can be reviewed before anything is built.

## Decision

Features are planned with [OpenSpec](https://github.com/Fission-AI/OpenSpec) (version 2.4.1 at setup).
Each change starts as a proposal in `openspec/changes/<name>/` with the why, a design, the tasks and
the behaviour as requirements. Once built and merged, the change is archived and its requirements
become the current specs in `openspec/specs/`.

## Consequences

- ADRs (ADR-0001) record why; OpenSpec specs record what the app does.
- OpenSpec skills for Claude Code are committed in `.claude/skills/` and `.agents/skills/`.
