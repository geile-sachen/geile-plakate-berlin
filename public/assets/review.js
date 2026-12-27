// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Review page: one category at a time with the poster in view, and the poster
// full screen with zoom. Without this script the page is one long form.
'use strict';
(function () {
  const form = document.querySelector('form.review');
  if (!form) return;

  // The upload progress may stick to the top of the screen; the poster goes below it.
  const uploads = document.getElementById('uploads');
  if (uploads) {
    new ResizeObserver(function () {
      form.style.setProperty('--uploads', uploads.offsetHeight + 'px');
    }).observe(uploads);
  }

  // ---- One category at a time ----
  const steps = Array.from(form.querySelectorAll('section'));
  const where = form.querySelector('.where');
  const jump = where.querySelector('select');
  const mode = where.querySelector('.mode');
  const rule = where.querySelector('.rule');
  const back = form.querySelector('.back');
  const next = form.querySelector('.next');
  const save = form.querySelector('[name=save]');
  const done = form.querySelector('[name=done]');
  let single = 'steps' in form.dataset;
  let current = 0;
  let saving = Promise.resolve();

  const openSuggestions = function (step) { return step.querySelector('.chip.ai') !== null; };
  const confirmedTags = function (step) { return step.querySelector('.chip:not(.ai) input:checked') !== null; };

  /** Where to go on: after what was confirmed on an earlier visit. */
  function firstOpen() {
    const last = steps.findLastIndex(confirmedTags);
    if (last < 0) return 0;
    const open = steps.findIndex(openSuggestions);
    return open >= 0 ? open : Math.min(last + 1, steps.length - 1);
  }

  function showRule() {
    const data = steps[current].dataset;
    const n = steps[current].querySelectorAll('.chip input:checked').length;
    rule.textContent = data.rule || '';
    rule.classList.toggle('hint', 'rule' in data && (n < Number(data.min) || (data.max !== '' && n > Number(data.max))));
  }

  function show() {
    const last = current === steps.length - 1;
    form.classList.toggle('single', single);
    steps.forEach(function (step, i) { step.hidden = single && i !== current; });
    where.querySelector('.step').hidden = !single;
    where.querySelector('.count').textContent = (current + 1) + ' / ' + steps.length;
    where.querySelector('progress').max = steps.length;
    where.querySelector('progress').value = current + 1;
    jump.value = String(current);
    mode.textContent = single ? mode.dataset.all : mode.dataset.single;
    back.hidden = !single;
    back.disabled = current === 0;
    next.hidden = !single || last;
    save.hidden = single;
    done.hidden = single && !last;
    showRule();
  }

  function go(to) {
    current = to;
    show();
    // A long category may have been scrolled; start the next one at its top.
    const top = form.getBoundingClientRect().top - (uploads ? uploads.offsetHeight : 0);
    if (top < 0) window.scrollBy(0, top);
  }

  /** Saves the ticks of one category. If that fails, "Done" still sends them all. */
  function confirmStep(index) {
    const step = steps[index];
    jump.options[index].textContent = '✓ ' + step.dataset.name;
    if (!step.dataset.family) return;
    const data = new FormData();
    data.append('csrf', form.elements.csrf.value);
    data.append('family', step.dataset.family);
    step.querySelectorAll('input:checked').forEach(function (box) { data.append('tags[]', box.value); });
    saving = saving.then(function () {
      return fetch(form.dataset.confirm, { method: 'POST', body: data });
    }).then(function (answer) {
      if (!answer.ok || answer.redirected) return;
      step.querySelectorAll('.chip.ai').forEach(function (chip) {
        chip.classList.remove('ai');
        chip.querySelector('i').remove();
      });
    }).catch(function () {});
  }

  steps.forEach(function (step, i) { jump.add(new Option(step.dataset.name, String(i))); });
  jump.addEventListener('change', function () { go(Number(jump.value)); });
  back.addEventListener('click', function () { go(current - 1); });
  next.addEventListener('click', function () { confirmStep(current); go(current + 1); });
  mode.addEventListener('click', function () { single = !single; go(current); });
  form.addEventListener('change', showRule);
  current = firstOpen();
  where.hidden = false;
  show();

  // ---- Poster full screen ----
  const link = form.querySelector('.enlarge');
  const viewer = document.querySelector('.viewer');
  if (!link || !viewer.showModal) return;
  const image = viewer.querySelector('img');
  const MAX = 8;
  const fingers = new Map();
  let scale = 1, x = 0, y = 0; // offset of the image centre from the screen centre
  let moved = false, lastTap = 0;

  function draw() {
    // Keep the poster on screen: it can be moved only as far as it sticks out.
    const limitX = Math.max(0, (image.offsetWidth * scale - viewer.clientWidth) / 2);
    const limitY = Math.max(0, (image.offsetHeight * scale - viewer.clientHeight) / 2);
    x = Math.max(-limitX, Math.min(limitX, x));
    y = Math.max(-limitY, Math.min(limitY, y));
    image.style.transform = 'translate(' + x + 'px,' + y + 'px) scale(' + scale + ')';
  }

  /** Zooms so that the point under the finger or mouse stays where it is. */
  function zoom(to, clientX, clientY) {
    to = Math.max(1, Math.min(MAX, to));
    const px = clientX - viewer.clientWidth / 2;
    const py = clientY - viewer.clientHeight / 2;
    x = px - (px - x) * to / scale;
    y = py - (py - y) * to / scale;
    scale = to;
    draw();
  }

  /** Middle of the fingers and the distance between two of them. */
  function grip() {
    const p = Array.from(fingers.values());
    const q = p[1] || p[0];
    return { x: (p[0].x + q.x) / 2, y: (p[0].y + q.y) / 2, d: Math.hypot(p[0].x - q.x, p[0].y - q.y) };
  }

  link.addEventListener('click', function (event) {
    if (event.ctrlKey || event.metaKey || event.shiftKey) return;
    event.preventDefault();
    image.src = link.href;
    fingers.clear();
    scale = 1; x = 0; y = 0;
    viewer.showModal();
    draw();
  });
  viewer.querySelector('.close').addEventListener('click', function () { viewer.close(); });
  viewer.addEventListener('wheel', function (event) {
    event.preventDefault();
    zoom(scale * Math.exp(-event.deltaY * (event.ctrlKey ? 0.01 : 0.002)), event.clientX, event.clientY);
  }, { passive: false });
  viewer.addEventListener('pointerdown', function (event) {
    if (event.target.closest('.close') || fingers.size === 2) return;
    if (fingers.size === 0) moved = false;
    else moved = true; // a second finger is never a tap
    fingers.set(event.pointerId, { x: event.clientX, y: event.clientY });
    viewer.setPointerCapture(event.pointerId);
  });
  viewer.addEventListener('pointermove', function (event) {
    const finger = fingers.get(event.pointerId);
    if (!finger) return;
    if (!moved && Math.hypot(event.clientX - finger.x, event.clientY - finger.y) < 6) return;
    moved = true;
    const before = grip();
    fingers.set(event.pointerId, { x: event.clientX, y: event.clientY });
    const after = grip();
    x += after.x - before.x;
    y += after.y - before.y;
    zoom(before.d > 0 ? scale * after.d / before.d : scale, after.x, after.y);
  });
  function lift(event) {
    if (!fingers.delete(event.pointerId) || event.type === 'pointercancel' || moved) return;
    const now = Date.now();
    if (now - lastTap < 350) {
      zoom(scale > 1 ? 1 : 3, event.clientX, event.clientY);
      lastTap = 0;
    } else {
      lastTap = now;
    }
  }
  viewer.addEventListener('pointerup', lift);
  viewer.addEventListener('pointercancel', lift);
  window.addEventListener('resize', function () { if (viewer.open) draw(); });
})();
