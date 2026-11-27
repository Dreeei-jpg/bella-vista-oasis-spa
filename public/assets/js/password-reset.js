'use strict';

(() => {
  const form = document.querySelector('[data-password-reset]');
  if (!form) return;
  const token = new URLSearchParams(window.location.hash.slice(1)).get('token');
  const message = document.querySelector('[data-reset-message]');
  const showError = text => { message.textContent = text; message.hidden = false; };
  if (window.location.hash) history.replaceState(null, '', window.location.pathname);
  if (!token || !/^[a-f0-9]{64}$/.test(token)) {
    showError('Open your complete reset link. If it has expired, request a new one.');
    return;
  }
  form.hidden = false;
  const submit = form.querySelector('[type="submit"]');
  form.addEventListener('submit', async event => {
    if (event.defaultPrevented) return;
    event.preventDefault();
    if (submit.disabled || !form.reportValidity()) return;
    submit.disabled = true;
    message.hidden = true;
    const data = new FormData(form);
    data.set('token', token);
    try {
      const response = await fetch(form.action, {method:'POST', body:data, headers:{Accept:'application/json'}});
      const result = await response.json();
      if (response.ok && result.redirect) { window.location.assign(result.redirect); return; }
      showError(result.error || 'We could not reset your password. Please try again.');
    } catch { showError('We could not reach the site. Check your connection and try again.'); }
    finally { submit.disabled = false; }
  });
})();
