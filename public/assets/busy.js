// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Buttons with data-busy="text" show a spinner and that text from the moment
// their form is sent until the next page arrives, and send it only once.
'use strict';
(function () {
  for (const button of document.querySelectorAll('button[data-busy]')) {
    const form = button.form;
    const label = button.textContent;
    form.addEventListener('submit', function (event) {
      event.preventDefault();
      if (button.disabled) return;
      button.disabled = true;
      button.classList.add('busy');
      button.textContent = button.dataset.busy;
      // Let the browser draw the spinner first; some stop drawing once the next page loads.
      setTimeout(function () { form.submit(); }, 50);
    });
    // Back button: the browser may bring this page back as it was left.
    window.addEventListener('pageshow', function (event) {
      if (!event.persisted) return;
      button.disabled = false;
      button.classList.remove('busy');
      button.textContent = label;
    });
  }
})();
