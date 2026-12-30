// SPDX-License-Identifier: AGPL-3.0-or-later
// Design drafts: switching between draft 1 and 2 keeps the open view or poster.
document.querySelectorAll('.entwurf a').forEach((a) => {
  a.addEventListener('click', () => { a.hash = location.hash; });
});

// Links to other sites open in a new tab (etarak-36, 2026-12-30), also those the page writes later.
document.addEventListener('click', (e) => {
  const a = e.target.closest && e.target.closest('a[href]');
  if (a && /^https?:$/.test(a.protocol) && a.origin !== location.origin) {
    a.target = '_blank';
    a.rel = 'noopener';
  }
}, true);
