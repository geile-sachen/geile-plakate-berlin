// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Pull down to refresh, for the app opened from the iPhone's home screen
// (spec: admin-interface). Safari and Android have this gesture themselves.
// It stays off while something could get lost: with changes in a form that
// does not save them itself, while a picture or the menu is open, and on the
// upload page (upload.js may hold photos there that are not stored yet).
'use strict';
(function () {
  if (navigator.standalone !== true || document.getElementById('upload')) return;
  const hint = document.getElementById('refresh');
  const FAR = 110; // pixels to pull

  let from = null;     // where the finger touched, or null when this is not a pull
  let far = false;
  let changed = false;
  // A form that saves each change itself (review.js) has nothing to lose.
  document.addEventListener('input', e => { if (!e.target.closest('form[data-autosave]')) changed = true; });

  const show = text => { hint.textContent = text; hint.hidden = text === ''; };
  const stop = () => { from = null; far = false; show(''); };

  document.addEventListener('touchstart', e => {
    stop();
    const busy = changed || document.querySelector('dialog[open], :popover-open')
      || e.target.closest('input, textarea, select');
    if (!busy && e.touches.length === 1 && window.scrollY <= 0) {
      from = { x: e.touches[0].clientX, y: e.touches[0].clientY };
    }
  }, { passive: true });

  document.addEventListener('touchmove', e => {
    if (!from) return;
    const down = e.touches[0].clientY - from.y;
    const aside = Math.abs(e.touches[0].clientX - from.x);
    // Two fingers enlarge; up or sideways is ordinary scrolling.
    if (e.touches.length > 1 || down < -10 || aside > Math.max(30, down)) { stop(); return; }
    far = down >= FAR;
    show(down < 30 ? '' : far ? hint.dataset.release : hint.dataset.pull);
  }, { passive: true });

  document.addEventListener('touchend', () => {
    if (!from) return;
    if (!far) { stop(); return; }
    from = null;
    show(hint.dataset.busy);
    location.reload();
  });
  document.addEventListener('touchcancel', stop);
  // Back to a page that the browser had kept.
  window.addEventListener('pageshow', stop);
})();
