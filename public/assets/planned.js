// SPDX-License-Identifier: AGPL-3.0-or-later
// "Geplant": drag an entry by its handle onto another place, with a mouse or a
// finger (spec: publishing-queue). Dropping puts it on the date of that place;
// the server decides, and the page is loaded again. Without this script the
// buttons under "Verschieben" do the same.
(() => {
  const list = document.querySelector('ol.planned[data-drag]');
  const csrf = document.querySelector('input[name=csrf]');
  if (!list || !csrf) {
    return;
  }
  const entries = () => Array.from(list.children);
  // The dates stay where they are; the entries move between them.
  const slots = entries().map((li) => li.dataset.slot);
  list.querySelectorAll('.handle').forEach((handle) => { handle.hidden = false; });

  list.addEventListener('pointerdown', (start) => {
    const handle = start.target.closest('.handle');
    if (!handle || start.button !== 0) {
      return;
    }
    start.preventDefault();
    const li = handle.closest('li');
    const from = entries().indexOf(li);
    // Moving the entry in the page ends a pointer capture, so the whole window listens.
    li.classList.add('dragging');

    const move = (event) => {
      if (event.pointerId !== start.pointerId) {
        return;
      }
      // Near the top or bottom of the screen the page follows the finger.
      const edge = 60;
      if (event.clientY < edge) {
        window.scrollBy(0, -12);
      } else if (event.clientY > window.innerHeight - edge) {
        window.scrollBy(0, 12);
      }
      const over = document.elementFromPoint(event.clientX, event.clientY)?.closest('ol.planned > li');
      if (!over || over === li || over.parentNode !== list) {
        return;
      }
      const box = over.getBoundingClientRect();
      list.insertBefore(li, event.clientY > box.top + box.height / 2 ? over.nextSibling : over);
    };
    const end = (event) => {
      if (event.pointerId !== start.pointerId) {
        return;
      }
      window.removeEventListener('pointermove', move);
      window.removeEventListener('pointerup', end);
      window.removeEventListener('pointercancel', end);
      li.classList.remove('dragging');
      const to = entries().indexOf(li);
      if (to === from) {
        return;
      }
      const body = new FormData();
      body.set('csrf', csrf.value);
      body.set('item', li.dataset.item);
      body.set('slot', slots[to]);
      li.classList.add('busy');
      fetch('/planned/move', { method: 'POST', body, credentials: 'same-origin' })
        .finally(() => { window.location.reload(); });
    };
    window.addEventListener('pointermove', move);
    window.addEventListener('pointerup', end);
    window.addEventListener('pointercancel', end);
  });
})();
