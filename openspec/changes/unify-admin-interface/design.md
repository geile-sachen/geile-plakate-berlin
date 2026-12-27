## Context

Plain PHP pages with one stylesheet and no build step (ADR-0002). One person uses the app, mostly on a phone.

## Decisions

- **Own base values instead of a ready-made design system.** Libraries are built for many teams and
  screens, and would add a dependency to a handful of pages. The values are CSS custom properties at the
  top of `app.css`; dark mode only changes the colours.
- **Almost black and white.** The posters bring the colour. Red, orange and green only mean error, hint
  and success.
- **System font.** It loads instantly and reads well on every device.
- **Lines and shapes have jobs.** Fields have an outline, secondary buttons a grey surface, tags are round.
- **A test guards the values.** `DesignValuesTest` fails when a rule has its own colour, font size, distance
  or corner. New values are possible, but as a deliberate addition at the top.
- **The overview uses the real classes,** so it cannot show an old state.
- **"More" is a native popover,** which closes on a tap elsewhere without a script. Browsers older than
  2024 show its links in the header all the time instead.

## Risks

- Every page changes its look at once. Functions are covered by the existing tests; the look is checked by
  the owner.
