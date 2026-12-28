// SPDX-License-Identifier: AGPL-3.0-or-later
//
// "Use it" next to the AI's version of a text: puts that version into the field.
// Nothing is saved until the form is.
'use strict';
document.addEventListener('click', function (event) {
  const button = event.target.closest('button[data-take]');
  if (!button) return;
  const field = button.form && button.form.elements[button.dataset.take];
  if (!field) return;
  field.value = button.dataset.text;
  field.dispatchEvent(new Event('input', { bubbles: true }));
  field.focus();
});
