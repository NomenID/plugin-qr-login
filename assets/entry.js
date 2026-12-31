/*
 * Copyright (c) 2025-2026 Yunyun (Wang Yaoze)
 * Licensed under the Apache License, Version 2.0.
 */

(function () {
  'use strict';

  var mounted = new WeakSet();
  var scanQueued = false;

  function make(tag, className, text) {
    var node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text;
    return node;
  }

  function loginProps() {
    var node = document.getElementById('login-props');
    if (!node) return {};
    try {
      return JSON.parse(node.textContent || '{}');
    } catch (error) {
      return {};
    }
  }

  function normalizePoll(value) {
    var ms = parseInt(value, 10);
    if (!Number.isFinite(ms) || ms < 10) return 500;
    return Math.min(10000, ms);
  }

  function svgIcon(paths, size) {
    var ns = 'http://www.w3.org/2000/svg';
    var svg = document.createElementNS(ns, 'svg');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('width', size || 18);
    svg.setAttribute('height', size || 18);
    svg.setAttribute('fill', 'none');
    svg.setAttribute('stroke', 'currentColor');
    svg.setAttribute('stroke-width', '2');
    svg.setAttribute('stroke-linecap', 'round');
    svg.setAttribute('stroke-linejoin', 'round');
    svg.setAttribute('aria-hidden', 'true');
    paths.forEach(function (d) {
      var p = document.createElementNS(ns, 'path');
      p.setAttribute('d', d);
      svg.appendChild(p);
    });
    return svg;
  }

  function mount(container) {
    if (mounted.has(container)) return;
    if (!container.isConnected) return;
    mounted.add(container);

    var strings = {};
    try {
      strings = JSON.parse(container.dataset.strings || '{}');
    } catch (error) {
      strings = {};
    }

    var props = loginProps();
    var autoOpen = container.getAttribute('data-open') === '1';
    var expanded = false;
    var token = '';
    var pollTimer = null;
    var expiresAt = 0;
    var pollMs = 500;
    var csrf = container.getAttribute('data-csrf') || props.csrf || '';
    var redirectTo = container.getAttribute('data-redirect') || props.redirectTo || '/dashboard';

    var trigger = make('button', 'qr-login__trigger');
    trigger.type = 'button';
    trigger.setAttribute('aria-expanded', 'false');

    var iconWrap = make('span', 'qr-login__icon');
    iconWrap.appendChild(make('span', 'icon icon-qr-login-scan'));
    trigger.appendChild(iconWrap);

    var copy = make('span', 'qr-login__copy');
    copy.appendChild(make('strong', '', strings.scan || 'Scan with your phone'));
    copy.appendChild(make('small', '', strings.subtitle || 'Use the scanner in your account app.'));
    trigger.appendChild(copy);

    var chevron = svgIcon(['m6 9 6 6 6-6'], 16);
    chevron.classList.add('qr-login__chevron');
    trigger.appendChild(chevron);

    var panel = make('div', 'qr-login__panel');
    panel.hidden = true;

    var code = make('div', 'qr-login__code');
    var side = make('div', 'qr-login__side');
    var status = make('p', 'qr-login__status');
    status.setAttribute('role', 'status');
    status.setAttribute('aria-live', 'polite');
    var statusDot = make('span', 'qr-login__status-dot');
    var statusText = make('span', '', strings.waiting || 'Waiting for confirmation…');
    status.appendChild(statusDot);
    status.appendChild(statusText);

    var hint = make('p', 'qr-login__hint', strings.hint || 'Point your phone at the code.');
    var baseHint = hint.textContent;
    var refresh = make('button', 'qr-login__refresh', strings.refresh || 'Refresh the QR code');
    refresh.type = 'button';
    refresh.hidden = true;

    var error = make('p', 'qr-login__error');
    error.hidden = true;

    side.appendChild(status);
    side.appendChild(hint);
    side.appendChild(error);
    side.appendChild(refresh);
    panel.appendChild(code);
    panel.appendChild(side);

    if (autoOpen) {
      trigger.hidden = true;
    }

    container.appendChild(trigger);
    container.appendChild(panel);

    function setStatus(text, waiting) {
      statusText.textContent = text;
      statusDot.hidden = !waiting;
    }

    function showError(text) {
      error.textContent = text;
      error.hidden = false;
      statusDot.hidden = true;
      refresh.hidden = false;
    }

    function clearError() {
      error.hidden = true;
      error.textContent = '';
    }

    function stopPolling() {
      if (pollTimer) {
        clearTimeout(pollTimer);
        pollTimer = null;
      }
    }

    function schedule(delay) {
      stopPolling();
      if (!expanded || !token) return;
      pollTimer = setTimeout(poll, delay);
    }

    function renderQr(url) {
      code.replaceChildren();
      if (!window.NomenQr || typeof window.NomenQr.render !== 'function') {
        showError(strings.createError || "Couldn't create the QR code. Try again.");
        return;
      }
      var result = window.NomenQr.render(url);
      var ns = 'http://www.w3.org/2000/svg';
      var svg = document.createElementNS(ns, 'svg');
      svg.setAttribute('viewBox', '0 0 ' + (result.size + 8) + ' ' + (result.size + 8));
      svg.setAttribute('shape-rendering', 'crispEdges');
      svg.setAttribute('role', 'img');
      svg.setAttribute('aria-label', strings.scan || 'Scan with your phone');
      var path = document.createElementNS(ns, 'path');
      path.setAttribute('d', result.path);
      svg.appendChild(path);
      code.appendChild(svg);
    }

    function coverQr(label, ok) {
      code.replaceChildren();
      var cover = make('div', 'qr-login__cover' + (ok ? ' qr-login__cover--ok' : ''));
      cover.appendChild(svgIcon(['m5 12.5 4.5 4.5L19 7.5'], 30));
      cover.appendChild(make('span', '', label));
      code.appendChild(cover);
    }

    async function create() {
      stopPolling();
      token = '';
      clearError();
      refresh.hidden = true;
      hint.textContent = baseHint;
      setStatus(strings.waiting || 'Waiting for confirmation…', true);
      code.replaceChildren();

      if (!csrf) {
        showError(strings.createError || "Couldn't create the QR code. Try again.");
        return;
      }

      try {
        var body = new URLSearchParams();
        body.set('_csrf', csrf);
        body.set('redirect_to', redirectTo);
        var response = await fetch('/qr-login/create', {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: body.toString()
        });
        var data = await response.json();
        if (!response.ok || !data.ok) {
          showError(data.message || strings.createError || "Couldn't create the QR code. Try again.");
          return;
        }
        token = data.token;
        pollMs = normalizePoll(data.poll);
        expiresAt = Date.now() + (data.expires_in || 120) * 1000;
        renderQr(data.url);
        setStatus(strings.waiting || 'Waiting for confirmation…', true);
        schedule(pollMs);
      } catch (error) {
        showError(strings.createError || "Couldn't create the QR code. Try again.");
      }
    }

    function expireQr() {
      stopPolling();
      token = '';
      setStatus(strings.expired || 'This QR code expired.', false);
      refresh.hidden = false;
    }

    async function poll() {
      if (!expanded || !token) return;
      if (!container.isConnected) {
        stopPolling();
        return;
      }
      if (Date.now() > expiresAt + 2000) {
        expireQr();
        return;
      }

      try {
        var body = new URLSearchParams();
        body.set('token', token);
        var response = await fetch('/qr-login/status', {
          method: 'POST',
          credentials: 'same-origin',
          headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
            'X-Requested-With': 'XMLHttpRequest'
          },
          body: body.toString()
        });
        var data = await response.json();

        if (response.status === 429 || data.state === 'rate') {
          var retryMs = Number(data.retry_after);
          schedule(Math.max(pollMs, Number.isFinite(retryMs) && retryMs > 0 ? retryMs * 1000 : 1000));
          return;
        }

        if (data.success) {
          setStatus(strings.confirmed || 'Confirmed. Signing you in…', false);
          coverQr(strings.confirmed || 'Confirmed', true);
          refresh.hidden = true;
          stopPolling();
          window.setTimeout(function () {
            window.location.href = data.redirect || redirectTo;
          }, 700);
          return;
        }

        if (data.state === '2fa') {
          stopPolling();
          window.location.href = data.redirect || '/2fa/verify';
          return;
        }

        if (data.state === 'denied') {
          stopPolling();
          token = '';
          setStatus(strings.denied || 'Sign-in was cancelled.', false);
          refresh.hidden = false;
          return;
        }

        if (data.state === 'expired' || data.state === 'invalid' || data.state === 'consumed') {
          expireQr();
          return;
        }

        if (data.state === 'pending' && data.scanned) {
          setStatus(strings.scanned || 'Confirm it on your phone.', false);
          coverQr(strings.scannedShort || 'Recognized', false);
          hint.textContent = strings.scannedHint || baseHint;
          refresh.hidden = false;
          schedule(pollMs);
          return;
        }

        schedule(pollMs);
      } catch (error) {
        showError(strings.statusError || "Couldn't check the QR code. Check your connection.");
        schedule(Math.max(3000, pollMs * 2));
      }
    }

    function open() {
      expanded = true;
      trigger.setAttribute('aria-expanded', 'true');
      panel.hidden = false;
      create();
    }

    function close() {
      expanded = false;
      trigger.setAttribute('aria-expanded', 'false');
      panel.hidden = true;
      token = '';
      stopPolling();
    }

    trigger.addEventListener('click', function () {
      if (expanded) close();
      else open();
    });

    refresh.addEventListener('click', function () {
      if (!expanded) return;
      create();
    });

    document.addEventListener('visibilitychange', function () {
      if (!expanded) return;
      if (document.hidden) {
        stopPolling();
      } else if (token) {
        poll();
      }
    });

    if (autoOpen) {
      open();
    }
  }

  function scan() {
    scanQueued = false;
    document.querySelectorAll('[data-qr-login-entry]').forEach(mount);
  }

  function queueScan() {
    if (scanQueued) return;
    scanQueued = true;
    window.requestAnimationFrame(scan);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', queueScan);
  } else {
    queueScan();
  }

  new MutationObserver(queueScan).observe(document.documentElement, {
    childList: true,
    subtree: true
  });
})();
