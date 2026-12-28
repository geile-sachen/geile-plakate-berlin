# Tidy up the settings

## Why

Since "More" was shortened, the settings page collects everything else: six equal buttons in a row,
then the language, then the whole form for AI suggestions. It is hard to see what is where, and the
page says nothing about the state of things, for example whether the AI runs or when the last backup
was downloaded.

## What Changes

- The settings become a list in four groups: **Collecting posters** (AI suggestions, iPhone shortcut),
  **Publishing** (website), **You** (account, backup, language) and **Technical** (log, building blocks).
- Each row leads to its own page and shows the current state on the right, for example
  "On · 1.84 $ of 5 $", "Hidden" or "Last 28.12.".
- A state that needs attention is shown as a hint: the AI has stopped (no key, spending stop reached,
  model gone), or the last backup is older than 30 days or there never was one.
- The AI form moves to its own page, **AI suggestions**, like every other setting.
- The language stays switchable with one tap, inside its row.
- All other addresses stay the same.

## Impact

- Capability `admin-interface`: the requirement "Settings in one place" is extended.
- New page `/settings/ai`; `/settings` no longer takes the AI form.
- No database change.
