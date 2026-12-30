## 1. Base values and building blocks

- [x] 1.1 Tests, then base values and a stylesheet that uses only them (scenarios "A colour outside the base values", "A font size, corner or distance outside the base values")
- [x] 1.2 Tests, then the menu with the open page marked (scenario "Where am I")
- [x] 1.3 Tests, then the overview page (scenarios "Look at everything at once", "A stranger opens the overview")
- [x] 1.4 Tests, then the language switch in the menu (scenario "Switch the language")
- [x] 1.5 Tests, then pulling down to refresh (scenario "Answer to a form"); the gesture itself checked by hand in Chromium
- [x] 1.6 Tests, then version and reload under "More" (scenarios "See the version", "Load the page again"); the order of the upload is in `tools/deploy.lftp`

## 2. Manual checks

- [x] 2.1 Claude: every page in light and dark, on phone and computer size
- [x] 2.2 Owner: look at the overview and the daily pages on the phone, and say what should change (owner checked it on 2026-12-30; page layouts to be revisited later)
- [x] 2.3 Owner: pull down to refresh in the app on the iPhone's home screen (owner checked it on 2026-12-30)
