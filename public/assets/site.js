// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Comfort for the public pages (spec: public-website). Every page works without
// this script. It stores one thing, and only for the tab: a chosen light or dark.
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

  // Light or dark: follows the device until one is picked; the underlined one is what shows now.
  const modes = document.querySelector('.modus');
  if (modes) {
    const mark = () => {
      const now = document.documentElement.dataset.modus || 'system';
      modes.querySelectorAll('button').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.modus === now)));
    };
    modes.addEventListener('click', (e) => {
      const b = e.target.closest('button[data-modus]');
      if (!b) return;
      // "System" takes the choice back: the page follows the device again and nothing stays stored.
      const chosen = b.dataset.modus === 'system' ? '' : b.dataset.modus;
      if (chosen) document.documentElement.dataset.modus = chosen;
      else delete document.documentElement.dataset.modus;
      try {
        if (chosen) sessionStorage.setItem('gp-modus', chosen);
        else sessionStorage.removeItem('gp-modus');
      } catch (err) {
        // Without storage the choice holds for this page only.
      }
      mark();
    });
    // A page brought back by the Back button reads the choice again.
    addEventListener('pageshow', () => {
      try {
        const kept = sessionStorage.getItem('gp-modus');
        if (kept) document.documentElement.dataset.modus = kept;
        else delete document.documentElement.dataset.modus;
      } catch (err) {
        // See above.
      }
      mark();
    });
    mark();
    modes.hidden = false;
  }

  // Beta, imprint and privacy open as a window over the page; the page behind stays where it was. About is a full page.
  // The window shows the text of the page at that address, so both always say the same.
  const textPage = /^\/(de|en)\/(beta|impressum|imprint|datenschutz|privacy)$/;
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
  // Title card (idea and layout by etarak-36): on arrival from outside the public pages the name stands
  // large on a card in DIN A proportions; its words fly into the name at the top left as the page
  // scrolls. Never with reduced motion; nothing is stored in the browser.
  function titleCard() {
    const card = $('#karte');
    if (!card || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    try {
      const from = document.referrer ? new URL(document.referrer) : null;
      if (from && from.origin === location.origin && /^\/(de|en)(\/|$)/.test(from.pathname)) return;
    } catch (e) {
      // An unreadable referrer counts as arrival from elsewhere.
    }
    const sheetCard = $('#karte-blatt');
    const spacer = $('#karte-abstand');
    const words = [...card.querySelectorAll('.karte-wort')];
    const targets = words.map((w) => $(`.name .${w.dataset.ziel}`));
    // Where the browser can tie an animation to the scroll position, it moves the words and fades the
    // card itself (keyframes built once); otherwise the script sets the transform per frame.
    const sheet = [...document.styleSheets].find((x) => x.href && x.href.includes('/assets/site.css'));
    const timeline = Boolean(sheet) && CSS.supports('animation-timeline: scroll()');
    const STEPS = 24;
    const ease = (p) => (p < 0.5 ? 2 * p * p : 1 - ((-2 * p + 2) ** 2) / 2);
    const veil = (e) => 1 - Math.max(0, (e - 0.4) / 0.6);
    let paths = [];
    let way = 1;
    let done = null;
    let size = '';
    let queued = false;

    // The card is fixed and the name scrolls with the page, so the target moves up while the word flies.
    const transformAt = (m, p) => {
      const e = ease(p);
      return `translate(${m.dx * e}px, ${(m.dy - p * way) * e}px) scale(${1 + (m.scale - 1) * e})`;
    };
    const rule = (name, text) => {
      const old = [...sheet.cssRules].findIndex((r) => r.name === name || r.selectorText === name);
      if (old >= 0) sheet.deleteRule(old);
      sheet.insertRule(text, sheet.cssRules.length);
    };
    const frames = (at) => Array.from({ length: STEPS + 1 }, (_, i) => `${((i * 100) / STEPS).toFixed(3)}% { ${at(i / STEPS)} }`).join(' ');

    const update = () => {
      queued = false;
      const p = Math.min(1, Math.max(0, scrollY / way));
      if (!timeline) {
        words.forEach((w, i) => { w.style.transform = transformAt(paths[i], p); });
        card.style.setProperty('--deck', veil(ease(p)));
      }
      if ((p >= 1) !== done) {
        done = p >= 1;
        document.body.classList.toggle('karte-laeuft', !done);
        card.style.visibility = done ? 'hidden' : '';
      }
    };

    // Start and end of each word are measured once. The way is the height of the spacer above the page
    // (small viewport height), so a phone's address bar sliding away changes nothing.
    const measure = () => {
      size = `${innerWidth} ${spacer.offsetHeight}`;
      words.forEach((w) => { w.style.animation = ''; w.style.transform = ''; w.style.fontSize = '100px'; });
      const widest = Math.max(...words.map((w) => w.scrollWidth));
      words.forEach((w) => { w.style.fontSize = ''; });
      if (widest) card.style.setProperty('--karte-schrift', `${(100 * sheetCard.clientWidth * 0.8) / widest}px`);
      way = spacer.offsetHeight;
      paths = words.map((w, i) => {
        const a = w.getBoundingClientRect();
        const z = targets[i].getBoundingClientRect();
        const scale = parseFloat(getComputedStyle(targets[i]).fontSize) / parseFloat(getComputedStyle(w).fontSize);
        return { dx: z.left - a.left, dy: z.top + scrollY - a.top + (z.height - a.height * scale) / 2, scale };
      });
      if (timeline) {
        const range = `0px ${way}px`;
        words.forEach((w, i) => {
          rule(`karte-wort-${i}`, `@keyframes karte-wort-${i} { ${frames((p) => `transform: ${transformAt(paths[i], p)};`)} }`);
          w.style.animation = `karte-wort-${i} linear both`;
          w.style.animationTimeline = 'scroll(root)';
          w.style.animationRange = range;
        });
        rule('karte-deck', `@keyframes karte-deck { ${frames((p) => `opacity: ${veil(ease(p)).toFixed(4)};`)} }`);
        const layers = '.karte::before, .karte-blatt::before, .karte-blatt::after';
        rule(layers, `${layers} { animation: karte-deck linear both; animation-timeline: scroll(root); animation-range: ${range}; }`);
      }
      done = null;
      update();
    };

    spacer.hidden = false;
    card.hidden = false;
    measure();
    document.fonts.ready.then(measure);
    addEventListener('scroll', () => {
      if (!queued) {
        queued = true;
        requestAnimationFrame(update);
      }
    }, { passive: true });
    addEventListener('resize', () => {
      if (size !== `${innerWidth} ${spacer.offsetHeight}`) measure();
    });
  }
  titleCard();
})();
