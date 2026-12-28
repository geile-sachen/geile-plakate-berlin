# 0006. AI tag suggestions through OpenRouter

- Status: Accepted
- Date: 2026-12-21
- Decided by: etarak-36

## Context

Tagging by hand is slow. Vision models can suggest tags and read poster text. The project prefers
open-weight models and uses OpenRouter. pixelfed.social does not allow "AI agents or LLMs" posting.

## Decision

- The app sends each photo to a vision model through OpenRouter, in one request per photo.
- The model returns, in a fixed structured format: tag suggestions from the vocabulary,
  proposals for new tags, the poster text, title, dates, venue, organiser and languages, a draft image
  description (alt text), and how confident it is overall. It does not name designers, because they are
  rarely printed on the poster (updated 2026-12-24).
- It also notes 4 to 5 observations about the design. They are never published; they help the owner write an
  optional sentence. This is on trial (added 2026-12-27).
- **The AI only suggests.** Nothing is published with a tag a person has not confirmed. Captions for
  social posts are built by the app from fields a person has checked (updated 2026-12-23; before, a
  person was to write them). The AI does not write captions.
- The model is a setting, not code. Open-weight models are tested first; a closed model serves as a
  baseline. The choice is made in a bake-off of about 20 posters in phase 1.
- **Chosen model (updated 2026-12-21): `anthropic/claude-sonnet-5.5`.** In the bake-off on 20 posters with
  taxonomy draft 2 it gave valid answers for every poster and the best rated tags (average 2.9 of 3,
  against 2.5 for Gemma 4 31B and 2.0 for Qwen 3.8 27B; Mistral Large 4 failed most answers). It costs
  about 2 cents per poster and answers in about 5 seconds. Gemma 4 31B stays the fallback: much
  cheaper, somewhat weaker. This departs from "open models first" because quality decides at this
  stage; the setting makes switching back easy.
- The AI step can be switched off; tagging works without it.

## Options considered

- **OpenRouter (chosen)**: one account and interface for many models; switching models is a setting.
- **One provider directly** (Google, Mistral, Anthropic): slightly cheaper per request, but locks in.
- **Self-hosted model**: impossible on shared hosting, a GPU server costs far more.

## Consequences

- Needs outbound HTTPS from the hosting (ADR-0003).
- The OpenRouter key has a monthly spending limit; OpenRouter privacy settings exclude providers that
  store or train on data.
- Poster text may try to manipulate the model. The model cannot act; its output is parsed strictly
  and reviewed (ADR-0012).
- Models disappear from OpenRouter, so the app must cope with a model being withdrawn.
