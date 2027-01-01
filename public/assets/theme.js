// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Light or dark as chosen in the view menu (spec: public-website). Runs in the head, before the page
// is drawn. The choice is kept in session storage: for this tab only, gone when it is closed.
try {
  const mode = sessionStorage.getItem('gp-modus');
  if (mode === 'hell' || mode === 'dunkel') document.documentElement.dataset.modus = mode;
} catch (e) {
  // No storage: the page follows the device.
}
