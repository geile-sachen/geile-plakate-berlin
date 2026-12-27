// SPDX-License-Identifier: AGPL-3.0-or-later
//
// "Copy" buttons: data-copy names the element whose text goes to the clipboard.
'use strict';
document.querySelectorAll('button[data-copy]').forEach(button => {
  const source = document.getElementById(button.dataset.copy);
  const label = button.textContent;
  button.addEventListener('click', async () => {
    try {
      await navigator.clipboard.writeText(source.textContent);
      button.textContent = button.dataset.copied;
      setTimeout(() => { button.textContent = label; }, 2000);
    } catch (e) {
      // No access to the clipboard: select the text, so that it can be copied by hand.
      getSelection().selectAllChildren(source);
    }
  });
});
