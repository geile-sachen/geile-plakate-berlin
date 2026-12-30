// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Review page: one category at a time with the poster in view. Without this
// script the page is one long form.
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
  const done = form.querySelector('[name=done]'); // only for a poster that is not finished yet
  let single = 'steps' in form.dataset;
  let current = 0;
  let saving = Promise.resolve();
  const problem = form.querySelector('.not-saved');
  const problems = new Map(); // step => why it is not saved
  const changed = new Set(); // steps with changes that are not saved yet

  const openSuggestions = function (step) { return 'family' in step.dataset && step.querySelector('.chip.ai') !== null; };
  const confirmedTags = function (step) { return 'family' in step.dataset && step.querySelector('.chip:not(.ai) input:checked') !== null; };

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
    save.hidden = single && !(last && !done);
    if (done) done.hidden = single && !last;
    showRule();
  }

  function go(to) {
    current = to;
    show();
    // A long category may have been scrolled; start the next one at its top.
    const top = form.getBoundingClientRect().top - (uploads ? uploads.offsetHeight : 0);
    if (top < 0) window.scrollBy(0, top);
  }

  /** Says which steps could not be saved, or nothing. */
  function showProblems() {
    problem.textContent = Array.from(problems.values()).join(' ');
    problem.hidden = problems.size === 0;
  }

  /**
   * Saves what one step holds. With "next" ($confirm) its tick appears once that worked, and the AI
   * suggestions it shows count as looked at. Otherwise (a change saved at once) untouched suggestions
   * stay open. If saving fails, a message says so, and "Done" still sends everything.
   */
  function saveStep(index, confirm, keepalive) {
    const step = steps[index];
    const data = new FormData();
    data.append('csrf', form.elements.csrf.value);
    data.append('ai_run', form.elements.ai_run.value);
    if (step.dataset.family) data.append('family', step.dataset.family);
    step.querySelectorAll('input, textarea').forEach(function (field) {
      if (!field.name) return;
      if (!confirm && field.closest('.chip.ai') && field.name === 'tags[]') {
        data.append('keep[]', field.value);
      } else if (field.type !== 'checkbox' || field.checked) {
        data.append(field.name, field.value);
      }
    });
    if (confirm) changed.delete(index);
    unsaved.delete(index);
    saving = saving.then(function () {
      return fetch(form.dataset.confirm, { method: 'POST', body: data, keepalive: Boolean(keepalive) });
    }).then(function (answer) {
      // A redirect leads to the sign-in page.
      return answer.redirected ? { ok: false } : answer.json();
    }).catch(function () { return { ok: false }; }).then(function (result) {
      if (confirm) jump.options[index].textContent = (result.ok ? '✓ ' : '') + step.dataset.name;
      if (result.ok) {
        problems.delete(index);
      } else {
        if (confirm) changed.add(index);
        unsaved.add(index);
        problems.set(index, result.error || form.dataset.notSaved.replace('{name}', step.dataset.name));
      }
      showProblems();
      if (!result.ok || !confirm || !step.dataset.family) return;
      step.querySelectorAll('.chip.ai').forEach(ownChip);
    });
  }

  /** A suggestion the owner has tapped, or confirmed with "next", is theirs. */
  function ownChip(chip) {
    chip.classList.remove('ai');
    const mark = chip.querySelector('i');
    if (mark) mark.remove();
  }

  // ---- Every change is saved at once, so that nothing is lost by leaving the page ----
  const unsaved = new Set(); // steps with changes that are not saved at all yet
  const timers = new Map();
  function saveSoon(index, wait) {
    unsaved.add(index);
    clearTimeout(timers.get(index));
    timers.set(index, setTimeout(function () { timers.delete(index); saveStep(index, false); }, wait));
  }
  function saveNow() {
    timers.forEach(function (timer) { clearTimeout(timer); });
    timers.clear();
    unsaved.forEach(function (index) { saveStep(index, false, true); });
  }
  window.addEventListener('pagehide', saveNow);
  document.addEventListener('visibilitychange', function () { if (document.hidden) saveNow(); });
  // The finished form takes over from here.
  form.addEventListener('submit', function () {
    timers.forEach(function (timer) { clearTimeout(timer); });
    timers.clear();
    unsaved.clear();
  });

  /** Leaving a step by another way than "next" confirms it too if something was changed there. */
  function leaveTo(to) {
    if (changed.has(current)) saveStep(current, true);
    go(to);
  }

  steps.forEach(function (step, i) { jump.add(new Option(step.dataset.name, String(i))); });
  jump.addEventListener('change', function () { leaveTo(Number(jump.value)); });
  back.addEventListener('click', function () { leaveTo(current - 1); });
  next.addEventListener('click', function () { saveStep(current, true); go(current + 1); });
  mode.addEventListener('click', function () { single = !single; go(current); });
  form.addEventListener('change', showRule);
  form.addEventListener('input', function (event) {
    const index = steps.indexOf(event.target.closest('section'));
    if (index < 0) return;
    changed.add(index);
    const chip = event.target.closest('.chip.ai');
    if (chip && event.target.name === 'tags[]') ownChip(chip);
    // A tap is saved right away, typing once it pauses.
    saveSoon(index, event.target.type === 'checkbox' ? 0 : 800);
  });
  current = firstOpen();
  where.hidden = false;
  show();
})();
