// SPDX-License-Identifier: AGPL-3.0-or-later
//
// A poster full screen with zoom, for every .enlarge link on the page. Without this script the link opens the image.
'use strict';
(function () {
  const viewer = document.querySelector('.viewer');
  if (!viewer || !viewer.showModal) return;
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

  document.addEventListener('click', function (event) {
    const link = event.target.closest('.enlarge');
    if (!link || event.ctrlKey || event.metaKey || event.shiftKey) return;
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
