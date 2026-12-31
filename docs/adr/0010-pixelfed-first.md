# 0010. Publish to Pixelfed first, other networks later

- Status: Accepted
- Date: 2026-12-21
- Decided by: etarak-36

## Context

The project prefers open, federated services. Running our own Pixelfed server is impossible on shared
hosting. No Pixelfed server dedicated to graphic design was found.

## Decision

- Start with one account on **pixelfed.social**, posted to automatically through the
  Mastodon-compatible API: photo with alt text, caption, tags as hashtags, designer credit
  (as a mention where possible) and a link to the poster's page.
- Captions use the same checked fields as the poster's page: title, designer, Kiez, date photographed
  and tags (updated 2026-12-23). The app fills them into a fixed pattern.
- To respect pixelfed.social's rule against "AI agents or LLMs", the AI does not write or post
  captions (ADR-0006).
- Other networks, in this order: Are.na; Bluesky, first through the Bridgy Fed bridge and only
  directly if the bridge falls short; Mastodon; Instagram later.

- As built (added 2026-12-31, change `publish-from-queue`): the caption follows the fixed pattern of
  `social_caption()`, hashtags come from `data/hashtags.json`. Pixelfed has its own switch in Settings >
  Kanäle and stays off until an account is connected and the website has its https address. Taking a
  poster down deletes its post, after the owner confirms. Connecting the account comes with the account.

## Consequences

- Each network is a small adapter behind a common interface, so adding one does not touch the core.
- The account can move to another server later; followers move, posts stay. The website keeps every
  poster, so re-posting is possible.
