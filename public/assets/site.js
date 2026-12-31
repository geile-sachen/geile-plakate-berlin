// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Comfort for the public pages (spec: public-website). Every page works without
// this script; it stores nothing in the browser.
(() => {
  const $ = (s, root = document) => root.querySelector(s);

  // Links to other sites open in a new tab (etarak-36, 2026-12-30).
  document.addEventListener('click', (e) => {
    const a = e.target.closest && e.target.closest('a[href]');
    if (a && /^https?:$/.test(a.protocol) && a.origin !== location.origin) {
      a.target = '_blank';
      a.rel = 'noopener';
    }
  }, true);

  // View menu: closes on a click elsewhere and with Escape.
  const menu = $('.anzeige');
  if (menu) {
    document.addEventListener('click', (e) => { if (menu.open && !menu.contains(e.target)) menu.open = false; });
  }

  // About, Beta, imprint and privacy open as a window over the page; the page behind stays where it was.
  // The window shows the text of the page at that address, so both always say the same.
  const textPage = /^\/(de|en)\/(ueber|about|beta|impressum|imprint|datenschutz|privacy)$/;
  const lang = document.documentElement.lang;
  let shell = null;
  let opener = null;
  let pageAddress = location.pathname + location.search;

  function close(back) {
    if (!shell || shell.hidden) return;
    shell.hidden = true;
    document.body.classList.remove('modal-offen');
    if (back) history.pushState(null, '', pageAddress);
    if (opener) opener.focus({ preventScroll: true });
  }

  function show(html, label) {
    if (!shell) {
      shell = document.createElement('div');
      shell.className = 'modal-huelle';
      shell.hidden = true;
      shell.innerHTML = '<div class="modal" role="dialog" aria-modal="true" tabindex="-1"><button class="modal-zu" type="button">×</button><div class="modal-inhalt"></div></div>';
      document.body.appendChild(shell);
      shell.addEventListener('click', (e) => { if (e.target === shell) close(true); });
      $('.modal-zu', shell).addEventListener('click', () => close(true));
      $('.modal-zu', shell).setAttribute('aria-label', lang === 'de' ? 'Schließen' : 'Close');
    }
    $('.modal-inhalt', shell).replaceChildren(html);
    $('.modal', shell).setAttribute('aria-label', label);
    shell.hidden = false;
    document.body.classList.add('modal-offen');
    $('.modal', shell).scrollTop = 0;
    $('.modal', shell).focus({ preventScroll: true });
  }

  async function open(a) {
    const answer = await fetch(a.href, { credentials: 'same-origin' });
    if (!answer.ok) throw new Error(String(answer.status));
    const page = new DOMParser().parseFromString(await answer.text(), 'text/html');
    const text = $('#inhalt .text', page);
    if (!text) throw new Error('no text');
    text.querySelector('.text-kopf')?.remove();
    opener = a;
    show(document.importNode(text, true), (page.title || '').split(' · ')[0]);
    history.pushState({ text: true }, '', a.pathname);
  }

  // Not on a text page itself: there the text is the page.
  if (!textPage.test(location.pathname)) {
    document.addEventListener('click', (e) => {
      const a = e.target.closest && e.target.closest('a[href]');
      if (!a || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
      if (a.origin !== location.origin || !textPage.test(a.pathname) || a.pathname.slice(1, 3) !== lang) return;
      e.preventDefault();
      // A link inside the window keeps the page behind it.
      if (!shell || shell.hidden) pageAddress = location.pathname + location.search;
      open(a).catch(() => { location.href = a.href; });
    });
    addEventListener('popstate', () => {
      if (location.pathname + location.search === pageAddress) close(false);
      else if (textPage.test(location.pathname)) location.reload();
    });
  }

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
      if (menu && menu.open) { menu.open = false; $('summary', menu).focus(); return; }
      close(true);
      return;
    }
    // Poster page: arrow keys turn the slideshow, then go on to the next poster.
    if (e.altKey || e.metaKey || e.ctrlKey || (shell && !shell.hidden)) return;
    if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return;
    if (e.target.closest && e.target.closest('input, textarea, select')) return;
    const rel = e.key === 'ArrowRight' ? 'next' : 'prev';
    const to = $(`.diashow a[rel="${rel}"]`) || $(`.weiter a[rel="${rel}"]`);
    if (to) location.href = to.href;
  });

  // Slideshow: a swipe on the image turns to the next or previous motif.
  const stage = $('.dia-buehne');
  if (stage && $('.diashow')) {
    let x0 = null;
    stage.addEventListener('touchstart', (e) => { x0 = e.touches[0].clientX; }, { passive: true });
    stage.addEventListener('touchend', (e) => {
      if (x0 === null) return;
      const dx = e.changedTouches[0].clientX - x0;
      x0 = null;
      const to = Math.abs(dx) > 40 && $(`.diashow a[rel="${dx < 0 ? 'next' : 'prev'}"]`);
      if (to) location.href = to.href;
    });
  }

  // List: a small preview follows the mouse (computers only).
  const list = $('.liste');
  if (list && matchMedia('(hover: hover)').matches) {
    const preview = document.createElement('img');
    preview.className = 'vorschau';
    preview.alt = '';
    preview.hidden = true;
    document.body.appendChild(preview);
    list.querySelectorAll('a[data-bild]').forEach((a) => {
      a.addEventListener('mouseenter', () => { preview.src = a.dataset.bild; preview.hidden = false; });
      a.addEventListener('mouseleave', () => { preview.hidden = true; });
      a.addEventListener('mousemove', (e) => { preview.style.left = e.clientX + 'px'; preview.style.top = e.clientY + 'px'; });
    });
  }
})();
