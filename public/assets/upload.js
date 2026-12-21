// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Upload page (spec: poster-intake). For each photo: read date and GPS with
// exifr, make a 2,500 px JPEG copy and a thumbnail in the browser (this also
// handles iPhone HEIC photos where the browser can decode them), then send
// original + copies, one photo at a time, with progress and retry.
'use strict';
(function () {
  const form = document.getElementById('upload');
  if (!form) return;
  const input = form.querySelector('input[type=file]');
  const queueEl = document.getElementById('queue');
  const T = JSON.parse(form.dataset.texts || '{}');
  const maxBytes = parseInt(form.dataset.max || '0', 10);
  const csrf = form.querySelector('input[name=csrf]').value;
  const queue = [];
  let busy = false;

  function pad(n) { return String(n).padStart(2, '0'); }

  async function readMeta(file) {
    const meta = {};
    if (!window.exifr) return meta;
    try {
      const x = await exifr.parse(file, { pick: ['DateTimeOriginal', 'CreateDate'], gps: true });
      const d = x && (x.DateTimeOriginal || x.CreateDate);
      if (d instanceof Date && !isNaN(d)) meta.taken = d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
      if (x && typeof x.latitude === 'number' && typeof x.longitude === 'number') {
        meta.lat = x.latitude.toFixed(6);
        meta.lng = x.longitude.toFixed(6);
      }
    } catch (e) { /* no metadata: the place can be set by hand */ }
    return meta;
  }

  async function decode(file) {
    if (window.createImageBitmap) {
      try { return await createImageBitmap(file, { imageOrientation: 'from-image' }); } catch (e) { /* fall through */ }
    }
    return await new Promise((resolve, reject) => {
      const img = new Image();
      const url = URL.createObjectURL(file);
      img.onload = () => { URL.revokeObjectURL(url); resolve(img); };
      img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('decode')); };
      img.src = url;
    });
  }

  function scaled(source, edge) {
    const w = source.width, h = source.height;
    const s = Math.min(1, edge / Math.max(w, h));
    const c = document.createElement('canvas');
    c.width = Math.max(1, Math.round(w * s));
    c.height = Math.max(1, Math.round(h * s));
    const ctx = c.getContext('2d');
    ctx.imageSmoothingQuality = 'high';
    ctx.drawImage(source, 0, 0, c.width, c.height);
    return new Promise(resolve => c.toBlob(resolve, 'image/jpeg', 0.85));
  }

  async function prepare(item) {
    item.meta = await readMeta(item.file);
    try {
      const bmp = await decode(item.file);
      item.large = await scaled(bmp, 2500);
      item.thumb = await scaled(bmp, 480);
      if (bmp.close) bmp.close();
    } catch (e) {
      item.large = item.thumb = null; // the server makes copies when it can
    }
  }

  function send(item) {
    return new Promise(resolve => {
      const fd = new FormData();
      fd.append('csrf', csrf);
      fd.append('original', item.file, item.file.name);
      if (item.large) fd.append('large', item.large, 'large.jpg');
      if (item.thumb) fd.append('thumb', item.thumb, 'thumb.jpg');
      for (const k in item.meta) fd.append(k, item.meta[k]);
      const xhr = new XMLHttpRequest();
      xhr.open('POST', form.action);
      xhr.upload.onprogress = ev => {
        if (ev.lengthComputable) setStatus(item, T.sending + ' ' + Math.round(100 * ev.loaded / ev.total) + ' %');
      };
      xhr.onload = () => {
        let r = null;
        try { r = JSON.parse(xhr.responseText); } catch (e) { /* not JSON */ }
        resolve(r || { ok: false, error: 'HTTP ' + xhr.status });
      };
      xhr.onerror = () => resolve({ ok: false, error: 'network' });
      xhr.send(fd);
    });
  }

  function setStatus(item, text, cls) {
    item.status.textContent = text;
    item.li.className = cls || '';
  }

  async function run() {
    if (busy) return;
    busy = true;
    while (queue.length) {
      const item = queue.shift();
      if (maxBytes && item.file.size > maxBytes) { fail(item, T.too_large); continue; }
      setStatus(item, T.preparing, 'active');
      if (!item.prepared) { await prepare(item); item.prepared = true; }
      setStatus(item, T.sending, 'active');
      const r = await send(item);
      if (r.ok) {
        setStatus(item, r.duplicate ? T.duplicate : T.done, 'ok');
        const a = document.createElement('a');
        a.href = r.url; a.textContent = T.open;
        item.status.append(' · ', a);
        if (form.action.endsWith('/replace')) { location.href = r.url; }
      } else {
        fail(item, r.error);
      }
    }
    busy = false;
  }

  function fail(item, error) {
    setStatus(item, T.failed + ': ' + (error || ''), 'failed');
    const b = document.createElement('button');
    b.type = 'button'; b.className = 'link'; b.textContent = T.retry;
    b.onclick = () => { b.remove(); setStatus(item, T.waiting); queue.push(item); run(); };
    item.status.append(' ', b);
  }

  function add(files) {
    for (const file of files) {
      const li = document.createElement('li');
      const name = document.createElement('span');
      name.textContent = file.name;
      const status = document.createElement('span');
      status.className = 'status';
      li.append(name, status);
      queueEl.append(li);
      const item = { file, li, status, prepared: false };
      setStatus(item, T.waiting);
      queue.push(item);
    }
    run();
  }

  input.addEventListener('change', () => { add(input.files); input.value = ''; });
  const drop = form.querySelector('.drop');
  ['dragenter', 'dragover'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.add('over'); }));
  ['dragleave', 'drop'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.remove('over'); }));
  drop.addEventListener('drop', e => add(e.dataTransfer.files));
})();
