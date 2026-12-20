// The server independently verifies the configured challenge and handles duplicate requests.
(() => {
  const form = document.querySelector('#registerform, #lostpasswordform, #fp-resend-form');
  if (!form) return;
  const button = form.querySelector('#wp-submit');
  if (!button) return;
  const status = document.createElement('p');
  status.setAttribute('role', 'status');
  status.hidden = true;
  button.closest('.submit').before(status);
  let busy = false;
  let timer;
  function restore() {
    clearTimeout(timer);
    busy = false;
    form.removeAttribute('aria-busy');
    button.removeAttribute('aria-disabled');
    status.hidden = true;
  }
  form.addEventListener('submit', event => {
    if (event.defaultPrevented) return;
    if (busy) {
      event.preventDefault();
      return;
    }
    const challenge = form.querySelector('.cf-turnstile, .h-captcha');
    const response = challenge?.matches('.h-captcha') ? 'h-captcha-response' : 'cf-turnstile-response';
    if (challenge && !form.elements.namedItem(response)?.value) {
      event.preventDefault();
      status.hidden = false;
      status.textContent = '请先完成人机验证。如果验证框未加载，请刷新页面后重试。';
      challenge.scrollIntoView({block: 'nearest'});
      return;
    }
    busy = true;
    status.hidden = false;
    status.textContent = '正在提交，请稍候，无需重复点击。';
    form.setAttribute('aria-busy', 'true');
    button.setAttribute('aria-disabled', 'true');
    timer = setTimeout(restore, 30000);
  });
  window.addEventListener('pageshow', restore);
})();
