// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Title card of the stream (layout idea by etarak-36, 2026-12-28): the three
// words start large on a card in DIN A proportions and travel to their places
// in the frame as the page scrolls. Only on arrival from outside the public
// pages (another site, a typed address, or the private app on the same domain),
// never with reduced motion; nothing is stored in the browser.
(() => {
  const splash = document.querySelector('.splash');
  if (!splash || matchMedia('(prefers-reduced-motion: reduce)').matches) {
    return;
  }
  try {
    const from = document.referrer ? new URL(document.referrer) : null;
    if (from && from.origin === location.origin && /^\/(de|en)(\/|$)/.test(from.pathname)) {
      return;
    }
  } catch (e) {
    // An unreadable referrer counts as arrival from elsewhere.
  }
  splash.hidden = false;
  document.documentElement.classList.add('splashing');
  const words = [...document.querySelectorAll('.frame .name span')];
  const marks = [...splash.querySelectorAll('.card span')];
  const rest = [...document.querySelectorAll('.frame nav, .frame .beta')];
  // Where the browser can tie an animation to the scroll position, it moves the words itself,
  // in step with the scrolling; the script only works out the path once.
  const sheet = [...document.styleSheets].find((s) => s.href && s.href.includes('/assets/site.css'));
  const timeline = Boolean(sheet) && CSS.supports('animation-timeline: scroll()');
  const STEPS = 24;
  let paths = [];
  let distance = 0;
  let width = 0;
  let arrived = null;
  let queued = false;

  // The words are set at their large size during the journey and scaled down, so they never
  // show as a blown-up picture of small letters; no layout work while scrolling.
  const transformAt = (path, p) => {
    const k = 1 - p * p * (3 - 2 * p);
    const left = path.from.left * k + path.to.left * (1 - k);
    const top = (path.from.top - p * distance) * k + path.to.top * (1 - k);
    const scale = (1 + (path.ratio - 1) * k) / path.ratio;
    return `translate(${left - path.base.left}px, ${top - path.base.top}px) scale(${scale})`;
  };
  const clear = () => {
    [...words, ...rest].forEach((el) => {
      el.style.animation = '';
      el.style.transform = '';
      el.style.fontSize = '';
      el.style.opacity = '';
    });
  };
  const animate = (el, name) => {
    el.style.animation = `${name} linear both`;
    el.style.animationTimeline = 'scroll(root)';
    el.style.animationRange = `0px ${distance}px`;
  };
  const keyframes = (name, frames) => {
    const old = [...sheet.cssRules].findIndex((r) => r.name === name);
    if (old >= 0) {
      sheet.deleteRule(old);
    }
    sheet.insertRule(`@keyframes ${name} { ${frames} }`, sheet.cssRules.length);
  };

  const update = () => {
    queued = false;
    const p = Math.min(1, Math.max(0, scrollY / distance));
    if (p >= 1) {
      // Arrived: back to the plain frame, which places the words and moves them when the footer pushes it up.
      if (!arrived) {
        clear();
        arrived = true;
      }
      return;
    }
    if (arrived) {
      measure();
      return;
    }
    if (!timeline) {
      words.forEach((word, i) => { word.style.transform = transformAt(paths[i], p); });
      rest.forEach((el) => { el.style.opacity = String(p); });
    }
  };
  const measure = () => {
    clear();
    arrived = false;
    width = innerWidth;
    distance = innerHeight * 0.6;
    paths = words.map((word, i) => {
      const to = word.getBoundingClientRect();
      const r = marks[i].getBoundingClientRect();
      const from = { left: r.left, top: r.top + scrollY };
      return { to, from, ratio: r.height / to.height, size: parseFloat(getComputedStyle(word).fontSize) };
    });
    words.forEach((word, i) => { word.style.fontSize = `${paths[i].size * paths[i].ratio}px`; });
    words.forEach((word, i) => { paths[i].base = word.getBoundingClientRect(); });
    if (timeline) {
      words.forEach((word, i) => {
        const frames = [];
        for (let s = 0; s <= STEPS; s++) {
          frames.push(`${(s * 100 / STEPS).toFixed(3)}% { transform: ${transformAt(paths[i], s / STEPS)}; }`);
        }
        keyframes(`splash-word-${i}`, frames.join(' '));
        animate(word, `splash-word-${i}`);
      });
      keyframes('splash-rest', 'from { opacity: 0; } to { opacity: 1; }');
      rest.forEach((el) => animate(el, 'splash-rest'));
    }
    update();
  };

  addEventListener('scroll', () => {
    if (!queued) {
      queued = true;
      requestAnimationFrame(update);
    }
  }, { passive: true });
  // Phones change the window height while the address bar slides away; only a new width calls for a new path.
  addEventListener('resize', () => {
    if (innerWidth !== width) {
      measure();
    }
  });
  document.fonts.ready.then(measure);
  splash.querySelector('.down').addEventListener('click', () => scrollTo({ top: innerHeight, behavior: 'smooth' }));
  measure();
})();
