/*
 * Copyright (c) 2025-2026 Yunyun (Wang Yaoze)
 * Licensed under the Apache License, Version 2.0.
 */

(function () {
  'use strict';

  var root = document.querySelector('[data-qr-confirm]');
  if (!root) return;

  var strings = {};
  try {
    var node = document.getElementById('qr-confirm-strings');
    strings = node ? JSON.parse(node.textContent || '{}') : {};
  } catch (error) {
    strings = {};
  }

  function tr(key, fallback) {
    return strings[key] || fallback;
  }

  root.querySelectorAll('[data-qr-time]').forEach(function (el) {
    var ts = parseInt(el.getAttribute('data-ts') || '0', 10);
    if (!ts) return;
    var diff = Math.max(0, Math.floor(Date.now() / 1000) - ts);
    if (diff < 10) {
      el.textContent = tr('justNow', 'Just now');
      return;
    }
    if (diff < 60) {
      el.textContent = tr('secondsAgo', '{:n} seconds ago').replace('{:n}', diff);
      return;
    }
    try {
      el.textContent = new Intl.DateTimeFormat(undefined, {
        hour: '2-digit',
        minute: '2-digit'
      }).format(new Date(ts * 1000));
    } catch (error) {
      el.textContent = tr('justNow', 'Just now');
    }
  });

  root.querySelectorAll('[data-qr-done]').forEach(function (button) {
    button.addEventListener('click', function () {
      if (window.history.length > 1) {
        window.history.back();
      } else {
        window.location.href = '/dashboard';
      }
    });
  });

  var form = root.querySelector('[data-qr-confirm-form]');
  if (!form) return;

  var token = root.getAttribute('data-token') || '';
  var error = document.createElement('p');
  error.className = 'qr-confirm__error';
  error.setAttribute('role', 'alert');
  error.hidden = true;
  form.appendChild(error);

  function setBusy(busy) {
    form.setAttribute('aria-busy', busy ? 'true' : 'false');
    form.querySelectorAll('button').forEach(function (button) {
      button.disabled = busy;
    });
  }

  function showError(message) {
    error.textContent = message;
    error.hidden = false;
  }

  form.addEventListener('submit', function (event) {
    event.preventDefault();
    if (form.getAttribute('aria-busy') === 'true') return;

    var submitter = event.submitter || form.querySelector('[data-qr-approve]');
    var deny = submitter && submitter.hasAttribute('data-qr-deny');
    var action = deny ? '/qr-login/deny' : '/qr-login/approve';
    var body = new FormData(form);
    body.delete('decision');

    setBusy(true);
    error.hidden = true;

    fetch(action, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'X-Requested-With': 'XMLHttpRequest',
        'Accept': 'application/json'
      },
      body: body
    })
      .then(function (response) {
        return response.json().catch(function () {
          return { ok: false };
        });
      })
      .then(function (data) {
        if (!data.ok) {
          if (['approved', 'consumed', 'denied', 'expired'].indexOf(data.state) !== -1) {
            window.location.reload();
            return;
          }
          throw new Error(data.message || (deny
            ? tr('denyError', "Couldn't cancel the sign-in. Try again.")
            : tr('approveError', "Couldn't confirm the sign-in. Try again.")));
        }

        var url = window.location.pathname + '?t=' + encodeURIComponent(token)
          + '&done=' + (deny ? 'denied' : 'approved');
        window.location.replace(url);
      })
      .catch(function (err) {
        setBusy(false);
        showError(err && err.message ? err.message : (deny
          ? tr('denyError', "Couldn't cancel the sign-in. Try again.")
          : tr('approveError', "Couldn't confirm the sign-in. Try again.")));
      });
  });
})();
