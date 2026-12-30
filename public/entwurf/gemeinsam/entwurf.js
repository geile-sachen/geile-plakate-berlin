// SPDX-License-Identifier: AGPL-3.0-or-later
// Design drafts: switching between draft 1 and 2 keeps the open view or poster.
document.querySelectorAll('.entwurf a').forEach((a) => {
  a.addEventListener('click', () => { a.hash = location.hash; });
});
