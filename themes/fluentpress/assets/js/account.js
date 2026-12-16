/* Native disclosure keeps the account actions available before scripts load. */
(function () {
  'use strict';

  var account = document.querySelector('.hf-account__details');
  if (!account) return;

  var trigger = account.querySelector('summary');
  document.addEventListener('pointerdown', function (event) {
    if (account.open && !account.contains(event.target)) account.open = false;
  });
  account.addEventListener('keydown', function (event) {
    if (account.open && event.key === 'Escape') {
      event.preventDefault();
      account.open = false;
      trigger.focus();
    }
  });
})();
