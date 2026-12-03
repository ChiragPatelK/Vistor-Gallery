/* Shared UI helpers (copy-to-clipboard buttons, confirmation prompts). */
(function () {
  'use strict';

  document.addEventListener('click', function (e) {
    var copyBtn = e.target.closest('[data-copy-target]');
    if (copyBtn) {
      var targetId = copyBtn.getAttribute('data-copy-target');
      var input = document.getElementById(targetId);
      if (input) {
        input.select();
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(input.value).catch(function () {});
        } else {
          document.execCommand('copy');
        }
        var orig = copyBtn.textContent;
        copyBtn.textContent = 'Copied!';
        setTimeout(function () {
          copyBtn.textContent = orig;
        }, 1500);
      }
      return;
    }

    var confirmTarget = e.target.closest('[data-confirm]');
    if (confirmTarget) {
      var msg = confirmTarget.getAttribute('data-confirm') || 'Are you sure?';
      if (!window.confirm(msg)) {
        e.preventDefault();
      }
    }
  });
})();
