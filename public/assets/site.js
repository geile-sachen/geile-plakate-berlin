// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Title card of the stream (layout idea by etarak-36, 2026-12-28): the three
// words start large on a card in DIN A proportions and travel to their places
// in the frame as the page scrolls. Only on arrival from another site, never
// with reduced motion; nothing is stored in the browser.
(() => {
  const splash = document.querySelector('.splash');
  if (!splash || matchMedia('(prefers-reduced-motion: reduce)').matches) {
    return;
  }
  try {
    if (document.referrer && new URL(document.referrer).origin === location.origin) {
      return;
    }
  } catch (e) {
    // An unreadable referrer counts as arrival from elsewhere.
  }
  splash.hidden = false;
  document.documentElement.classList.add('splashing');
  const words = [...document.querySelectorAll('.frame .name span')];
  const marks = [...splash.querySelectorAll('.card span')];
  const rest = [...document.querySelectorAll('nav.frame, .frame .beta')];
  let targets = [];
  let starts = [];
  let queued = false;

  const update = () => {
    queued = false;
    const p = Math.min(1, Math.max(0, scrollY / (innerHeight * 0.6)));
    const k = 1 - p * p * (3 - 2 * p);
    words.forEach((word, i) => {
      const from = starts[i];
      const to = targets[i];
      const scale = 1 + (from.height / to.height - 1) * k;
      word.style.transform = `translate(${(from.left - to.left) * k}px, ${(from.top - to.top) * k}px) scale(${scale})`;
    });
    rest.forEach((el) => { el.style.opacity = String(p); });
  };
  const measure = () => {
    words.forEach((word) => { word.style.transform = ''; });
    targets = words.map((word) => word.getBoundingClientRect());
    // Where the words sit on the card before any scrolling; they glide from there to the frame.
    starts = marks.map((mark) => {
      const r = mark.getBoundingClientRect();
      return { left: r.left, top: r.top + scrollY, height: r.height };
    });
    update();
  };

  addEventListener('scroll', () => {
    if (!queued) {
      queued = true;
      requestAnimationFrame(update);
    }
  }, { passive: true });
  addEventListener('resize', measure);
  document.fonts.ready.then(measure);
  splash.querySelector('.down').addEventListener('click', () => scrollTo({ top: innerHeight, behavior: 'smooth' }));
  measure();
})();
