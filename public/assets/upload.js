// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Uploads (spec: poster-intake). Loaded on every page of the private area, so
// that uploads go on while the owner looks at other pages:
//
// - Picked photos are first copied into the browser's own storage (IndexedDB).
//   Whichever page is open sends them, one at a time. Leaving a page breaks off
//   the photo being sent; the next page sends that one again.
// - For each photo: ask by checksum whether the app has it already, read date
//   and GPS with exifr, make a 2,500 px JPEG copy and a thumbnail (this also
//   handles iPhone HEIC photos where the browser can decode them), then send
//   original + copies.
// - With several tabs open, a lock makes sure that only one of them sends.
// - If the browser refuses to store a photo, it stays in the page's memory and
//   the bar asks the owner to stay on the page.
//
// "Replace image" sends its single photo directly and stores nothing.
'use strict';
(function () {
  const bar = document.getElementById('uploads');
  if (!bar) return;
  const T = JSON.parse(bar.dataset.texts);
  const maxBytes = parseInt(bar.dataset.max, 10);
  const csrf = document.querySelector('input[name=csrf]').value;
  const form = document.getElementById('upload');
  const queueEl = document.getElementById('queue');
  const replacing = !!form && form.getAttribute('action') !== '/upload';

  /* ---- Photos on this device ---- */

  // Items: {id, name, size, state: waiting|done|failed, error, again, sent, duplicate, url}.
  // "again": the failure may be temporary, so the next page tries once more.
  // "sent": sending was started before, so the app may have the photo from us.
  const memory = new Map(); // id => {item, file, stay}: not stored yet, or (stay) refused by the browser

  let left = false; // the owner has gone to another page
  const database = new Promise(resolve => {
    try {
      const open = indexedDB.open('geileplakate-uploads', 1);
      open.onupgradeneeded = () => {
        open.result.createObjectStore('items', { keyPath: 'id' });
        open.result.createObjectStore('files');
      };
      open.onsuccess = () => resolve(open.result);
      open.onerror = () => resolve(null);
    } catch (e) { resolve(null); }
  });

  const working = new Set(); // transactions under way

  async function transaction(mode, work) {
    const db = await database;
    if (!db || left) throw new Error('no storage');
    return new Promise((resolve, reject) => {
      const tx = db.transaction(['items', 'files'], mode);
      working.add(tx);
      const request = work(tx.objectStore('items'), tx.objectStore('files'));
      tx.oncomplete = () => { working.delete(tx); resolve(request && request.result); };
      tx.onabort = () => { working.delete(tx); reject(tx.error || new Error('storage')); };
    });
  }

  async function allItems() {
    const stored = await transaction('readonly', items => items.getAll()).catch(() => []);
    const all = new Map(stored.map(item => [item.id, item]));
    memory.forEach((entry, id) => all.set(id, entry.item));
    return [...all.values()].sort((a, b) => (a.id < b.id ? -1 : 1));
  }

  async function update(item) {
    if (memory.has(item.id)) return;
    await transaction('readwrite', (items, files) => {
      if (item.state === 'done') files.delete(item.id);
      return items.put(item);
    });
  }

  async function forget(ids) {
    ids.forEach(id => memory.delete(id));
    await transaction('readwrite', (items, files) => {
      ids.forEach(id => { items.delete(id); files.delete(id); });
    }).catch(() => { /* nothing stored */ });
  }

  async function fileOf(item) {
    const entry = memory.get(item.id);
    if (entry) return entry.file;
    const stored = await transaction('readonly', (items, files) => files.get(item.id));
    return stored && new File([stored.bytes], item.name, { type: stored.type });
  }

  /* ---- Preparing and sending one photo ---- */

  function pad(n) { return String(n).padStart(2, '0'); }

  let exifrLoading = null;
  function loadExifr() {
    return exifrLoading ||= new Promise(resolve => {
      const script = document.createElement('script');
      script.src = '/assets/vendor/exifr-lite-7.1.3.js';
      script.onload = script.onerror = resolve;
      document.head.append(script);
    });
  }

  async function readMeta(file) {
    const meta = {};
    await loadExifr();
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

  async function prepare(file) {
    const photo = { file, meta: await readMeta(file), large: null, thumb: null };
    try {
      const bmp = await decode(file);
      photo.large = await scaled(bmp, 2500);
      photo.thumb = await scaled(bmp, 480);
      if (bmp.close) bmp.close();
    } catch (e) {
      photo.large = photo.thumb = null; // the server makes copies when it can
    }
    return photo;
  }

  /**
   * Asks whether the app has this photo already. Returns an answer like send(),
   * or null to go on. Only saves time: the server checks again.
   */
  async function known(file) {
    let sha;
    try {
      const digest = new Uint8Array(await crypto.subtle.digest('SHA-256', await file.arrayBuffer()));
      sha = [...digest].map(b => b.toString(16).padStart(2, '0')).join('');
    } catch (e) { return null; }
    try {
      const response = await fetch('/upload/known?sha256=' + sha);
      if (response.redirected) return { ok: false, error: T.signed_out, again: true };
      const poster = await response.json();
      return poster.poster ? { ok: true, duplicate: true, url: poster.url } : null;
    } catch (e) { return { ok: false, error: T.network, again: true }; }
  }

  function send(photo, action, job, onProgress) {
    return new Promise(resolve => {
      const fd = new FormData();
      fd.append('csrf', csrf);
      fd.append('original', photo.file, photo.file.name);
      if (photo.large) fd.append('large', photo.large, 'large.jpg');
      if (photo.thumb) fd.append('thumb', photo.thumb, 'thumb.jpg');
      for (const k in photo.meta) fd.append(k, photo.meta[k]);
      const xhr = job.xhr = new XMLHttpRequest();
      xhr.open('POST', action);
      xhr.upload.onprogress = ev => { if (ev.lengthComputable) onProgress(ev.loaded / ev.total); };
      xhr.onload = () => {
        let r = null;
        try { r = JSON.parse(xhr.responseText); } catch (e) { /* not JSON, for example the sign-in page */ }
        r = r || { ok: false, error: 'HTTP ' + xhr.status };
        // 413 and 422 are about the photo itself; anything else may work later.
        r.again = !r.ok && xhr.status !== 413 && xhr.status !== 422;
        resolve(r);
      };
      xhr.onerror = xhr.onabort = () => resolve({ ok: false, error: T.network, again: true });
      xhr.send(fd);
    });
  }

  /** Sends one photo and returns the app's answer, or null if the page was left. */
  async function process(item, file, job) {
    const report = (text, part) => {
      active = { id: item.id, text, part };
      render();
      tell(false);
    };
    report(T.preparing, 0);
    const early = await known(file);
    if (job.stopped || early) return early;
    const photo = await prepare(file);
    if (job.stopped) return null;
    if (!item.sent) { item.sent = true; await update(item); }
    if (job.stopped) return null;
    report(T.sending, 0);
    let percent = 0;
    const answer = await send(photo, '/upload', job, part => {
      if (Math.floor(part * 100) === percent) return;
      percent = Math.floor(part * 100);
      report(T.sending + ' ' + percent + ' %', part);
    });
    return job.stopped ? null : answer;
  }

  /* ---- Working through the photos ---- */

  let job = null;     // the running round: {stopped, stop, xhr, abort}
  let more = false;   // something was added while a round was running
  let active = null;  // the photo being sent, here or in another tab: {id, text, part}

  async function next() {
    return (await allItems()).find(item => item.state === 'waiting'
      && (!memory.has(item.id) || memory.get(item.id).stay));
  }

  async function round(job) {
    let item;
    while (!job.stopped && (item = await next()) && !job.stopped) {
      const wasSent = item.sent;
      let answer;
      try {
        const file = await fileOf(item);
        answer = file ? await process(item, file, job) : { ok: false, error: T.unreadable };
      } catch (e) {
        answer = { ok: false, error: T.unreadable, again: true };
      }
      if (job.stopped || !answer) return;
      active = null;
      if (answer.ok) {
        item.state = 'done';
        item.duplicate = answer.duplicate && !wasSent;
        item.url = answer.url;
      } else {
        item.state = 'failed';
        item.error = answer.error;
        item.again = !!answer.again;
      }
      await update(item);
      await changed();
    }
  }

  async function run() {
    if (job) { more = true; return; }
    if (left || !await next()) return;
    if (job) { more = true; return; }
    const mine = job = { stopped: false, xhr: null, abort: new AbortController() };
    const stopped = new Promise(resolve => { mine.stop = resolve; });
    // Leaving the page frees the lock at once.
    const work = () => Promise.race([round(mine), stopped]);
    more = false;
    try {
      await (navigator.locks ? navigator.locks.request('geileplakate-uploads', { signal: mine.abort.signal }, work) : work());
    } catch (e) { /* page left while waiting for the lock, or storage gone */ }
    if (job === mine) job = null;
    if (more && !mine.stopped) run();
  }

  // Leaving the page. Safari may keep the old page asleep, and whatever it still
  // holds then (lock, storage) would keep the next page waiting, so let go of all.
  window.addEventListener('pagehide', () => {
    left = true;
    if (job) {
      job.stopped = true;
      job.stop();
      job.abort.abort();
      if (job.xhr) job.xhr.abort();
      active = null;
      tell(true);
    }
    working.forEach(tx => { try { tx.abort(); } catch (e) { /* just finished */ } });
    database.then(db => { if (db) db.close(); });
    if (channel) channel.close();
  });
  // Back to a page that the browser had kept: start afresh.
  window.addEventListener('pageshow', e => { if (e.persisted) location.reload(); });
  window.addEventListener('online', () => resume());
  // Phones stop uploads while another app is in front or the screen is off.
  document.addEventListener('visibilitychange', () => { if (!document.hidden) resume(); });
  // iPhones never show this question, so the bar says it too.
  window.addEventListener('beforeunload', e => {
    if ([...memory.values()].some(entry => entry.item.state === 'waiting')) e.preventDefault();
  });

  /** Goes on with what an earlier page left, and tries temporary failures once more. */
  async function resume() {
    for (const item of await allItems()) {
      if (item.state === 'failed' && item.again) {
        item.state = 'waiting';
        await update(item).catch(() => {});
      }
    }
    await changed();
    run();
  }

  /* ---- Several tabs ---- */

  const channel = window.BroadcastChannel ? new BroadcastChannel('geileplakate-uploads') : null;
  function tell(reload) { if (channel) channel.postMessage({ active, reload }); }
  if (channel) {
    channel.onmessage = async ev => {
      active = ev.data.active;
      if (ev.data.reload) { await refresh(); run(); } else { render(); }
    };
  }

  async function changed() {
    tell(true);
    await refresh();
  }

  /* ---- What the owner sees ---- */

  let items = [];
  let watched = false; // something was unfinished since this page was opened
  const rows = new Map();

  async function refresh() {
    items = await allItems();
    render();
  }

  function fill(text, values) { return text.replace(/\{(\w+)\}/g, (m, k) => values[k]); }

  function link(href, text) {
    const a = document.createElement('a');
    a.href = href;
    a.textContent = text;
    return a;
  }

  function action(text, onclick) {
    const b = document.createElement('button');
    b.type = 'button';
    b.className = 'link';
    b.textContent = text;
    b.onclick = onclick;
    return b;
  }

  function render() {
    renderBar();
    if (queueEl && !replacing) renderQueue();
  }

  const progressEl = bar.querySelector('progress');
  const textEl = bar.querySelector('.text');
  let barText = '';

  function renderBar() {
    const count = state => items.filter(item => item.state === state).length;
    const failed = count('failed'), done = count('done'), waiting = count('waiting');
    watched = watched || waiting > 0;
    bar.hidden = replacing || !(waiting || failed || (watched && done));
    if (bar.hidden) return;

    let total = 0, finished = 0;
    for (const item of items) {
      total += item.size;
      if (item.state !== 'waiting') finished += item.size;
      else if (active && active.id === item.id) finished += item.size * active.part;
    }
    progressEl.value = total ? finished / total : 0;

    const parts = [fill(waiting ? T.total : T.finished, { done, total: items.length })];
    if (failed) parts.push(fill(T.some_failed, { n: failed }));
    const entries = [...memory.values()].filter(entry => entry.item.state === 'waiting');
    if (entries.some(entry => !entry.stay)) parts.push(T.saving);
    else if (entries.length) parts.push(T.stay);
    else if (waiting && form) parts.push(T.leave);
    const text = parts.join(' · ');
    if (text === barText) return; // screen readers announce every change
    barText = text;
    textEl.textContent = text;
    if (!form) textEl.append(' · ', waiting || failed ? link('/upload', T.details) : link('/inbox', T.inbox));
  }

  function renderQueue() {
    const ids = new Set(items.map(item => item.id));
    rows.forEach((row, id) => { if (!ids.has(id)) { row.li.remove(); rows.delete(id); } });
    for (const item of items) {
      let row = rows.get(item.id);
      if (!row) {
        const li = document.createElement('li');
        const name = document.createElement('span');
        name.textContent = item.name;
        const status = document.createElement('span');
        status.className = 'status';
        li.append(name, status);
        queueEl.append(li);
        rows.set(item.id, row = { li, status, shown: '' });
      }
      const busy = item.state === 'waiting' && active && active.id === item.id;
      const shown = item.state + (busy ? active.text : item.error || '');
      if (shown === row.shown) continue;
      row.shown = shown;
      row.li.className = { waiting: busy ? 'active' : '', done: 'ok', failed: 'failed' }[item.state];
      if (item.state === 'done') {
        row.status.replaceChildren(item.duplicate ? T.duplicate : T.done, ' · ', link(item.url, T.open));
      } else if (item.state === 'failed') {
        row.status.replaceChildren(T.failed + ': ' + item.error + ' ', action(T.remove, async () => { await forget([item.id]); changed(); }));
        if (item.size <= maxBytes) row.status.append(' ', action(T.retry, async () => { item.state = 'waiting'; await update(item); await changed(); run(); }));
      } else {
        row.status.textContent = busy ? active.text : T.waiting;
      }
    }
  }

  /* ---- Upload page ---- */

  async function add(files) {
    const before = await allItems();
    if (before.length && before.every(item => item.state === 'done')) await forget(before.map(item => item.id));

    const batch = Date.now() + '-' + Math.random().toString(36).slice(2, 8) + '-';
    const added = files.map((file, i) => {
      const tooLarge = maxBytes > 0 && file.size > maxBytes;
      const item = { id: batch + String(i).padStart(5, '0'), name: file.name, size: file.size,
        state: tooLarge ? 'failed' : 'waiting', error: tooLarge ? T.too_large : '' };
      memory.set(item.id, { item, file, stay: false });
      return item;
    });
    await refresh();
    for (const item of added) {
      const entry = memory.get(item.id);
      if (!entry) continue; // removed meanwhile
      try {
        // Plain bytes, because Safari does not store files in private windows.
        const bytes = item.state === 'waiting' ? await entry.file.arrayBuffer() : null;
        await transaction('readwrite', (items, stored) => {
          if (bytes) stored.put({ bytes, type: entry.file.type }, item.id);
          return items.put(item);
        });
        memory.delete(item.id);
      } catch (e) {
        entry.stay = true;
      }
      await changed();
      run();
    }
  }

  /** "Replace image": one photo, sent at once. */
  async function replace(file) {
    const li = document.createElement('li');
    const name = document.createElement('span');
    name.textContent = file.name;
    const status = document.createElement('span');
    status.className = 'status';
    li.append(name, status);
    queueEl.append(li);
    const show = (text, cls) => { status.textContent = text; li.className = cls; };
    if (maxBytes > 0 && file.size > maxBytes) { show(T.failed + ': ' + T.too_large, 'failed'); return; }
    show(T.preparing, 'active');
    const photo = await prepare(file);
    show(T.sending, 'active');
    const r = await send(photo, form.action, {}, part => show(T.sending + ' ' + Math.floor(part * 100) + ' %', 'active'));
    if (r.ok) { location.href = r.url; return; }
    show(T.failed + ': ' + r.error + ' ', 'failed');
    status.append(action(T.retry, () => { li.remove(); replace(file); }));
  }

  if (form) {
    const take = files => { if (!replacing) add(files); else if (files.length) replace(files[0]); };
    const input = form.querySelector('input[type=file]');
    input.addEventListener('change', () => { take([...input.files]); input.value = ''; });
    const drop = form.querySelector('.drop');
    ['dragenter', 'dragover'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.add('over'); }));
    ['dragleave', 'drop'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.remove('over'); }));
    drop.addEventListener('drop', e => take([...e.dataTransfer.files]));
  }

  resume();
})();
