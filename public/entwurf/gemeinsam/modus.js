// SPDX-License-Identifier: AGPL-3.0-or-later
// Design drafts (etarak-36, 2026-12-30): sets the chosen light or dark mode
// before the page is drawn, so it does not flash.
(() => {
  try {
    const m = localStorage.getItem('gpb-modus');
    if (m && m !== 'auto') {
      document.documentElement.setAttribute('data-modus', m);
    }
  } catch (e) {
    // Without storage the device's setting applies.
  }
})();
