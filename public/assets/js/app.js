/*
  Shared behaviour for every visitor page (plain JavaScript, no libraries):
  - the mobile menu button
  - dismissing notices
  - asking for confirmation before forms marked with data-confirm
*/
(function () {
  'use strict';

  var toggle = document.querySelector('.nav-toggle');
  var nav = document.getElementById('site-nav');

  if (toggle && nav) {
    toggle.addEventListener('click', function () {
      var open = nav.classList.toggle('open');
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
  }

  document.addEventListener('click', function (event) {
    var button = event.target.closest('.notice-close');
    if (button && button.parentNode) {
      button.parentNode.remove();
    }
  });

  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (form && form.dataset && form.dataset.confirm) {
      if (!window.confirm(form.dataset.confirm)) {
        event.preventDefault();
      }
    }
  });
})();
