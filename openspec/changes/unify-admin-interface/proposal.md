## Why

The private app grew feature by feature, and almost every feature brought its own sizes, greys and
distances. Pages that do similar things look slightly different, and the menu takes two rows on a phone
without showing which page is open.

## What Changes

- A small set of base values for colours, font sizes, distances and corners. The stylesheet uses only these.
- One look for each building block: buttons, fields, tags, poster tiles and series, messages, progress,
  expandable rows and the header.
- A calmer header: the four daily pages stay visible, the open one is marked, and settings, account,
  language and sign-out are under "More".
- An overview page with all building blocks, linked from the settings, so the look can be judged in one place.

The public website is not part of this. It gets its own design.

## Capabilities

### New Capabilities
- `admin-interface`: how the private app looks and how its menu works.

### Modified Capabilities

None.

## Impact

`public/assets/app.css` is rewritten; the pages keep their content and functions. No database change,
no new dependency, no web font.
