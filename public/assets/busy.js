// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Buttons with data-busy="text" show a spinner and that text from the moment
// they send their form until the next page arrives. Meanwhile the form is
// locked: it is sent only once, and nothing typed while waiting gets lost.
'use strict';
(function () {
  for (const button of document.querySelectorAll('button[data-busy]')) {
    const form = button.form;
    const label = button.textContent;
    const sent = document.createElement('input');
    sent.type = 'hidden';
    sent.name = button.name;
    sent.value = button.value;
    form.addEventListener('submit', function (event) {
      if (event.submitter !== button) return;
      event.preventDefault();
      if (button.disabled) return;
      button.disabled = true;
      button.classList.add('busy');
      button.textContent = button.dataset.busy;
      form.inert = true;
      form.append(sent); // form.submit() leaves out the button
      // Let the browser draw the spinner first; some stop drawing once the next page loads.
      setTimeout(function () { form.submit(); }, 50);
    });
    // Back button: the browser may bring this page back as it was left.
    window.addEventListener('pageshow', function (event) {
      if (!event.persisted) return;
      button.disabled = false;
      button.classList.remove('busy');
      button.textContent = label;
      form.inert = false;
      sent.remove();
    });
  }
})();
