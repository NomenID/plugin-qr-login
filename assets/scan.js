/*
 * Copyright (c) 2025-2026 Yunyun (Wang Yaoze)
 * Licensed under the Apache License, Version 2.0.
 */

(function () {
  'use strict';

  var root = document.querySelector('[data-qr-scan]');
  if (!root) return;

  var video = root.querySelector('.qr-scan__video');
  var starting = root.querySelector('[data-qr-starting]');
  var errorBox = root.querySelector('[data-qr-error]');
  var errorTitle = root.querySelector('[data-qr-error-title]');
  var errorText = root.querySelector('[data-qr-error-text]');
  var retryBtn = root.querySelector('[data-qr-retry]');
  var switchBtn = root.querySelector('[data-qr-switch]');
  var torchBtn = root.querySelector('[data-qr-torch]');
  var closeBtn = root.querySelector('[data-qr-close]');
  var toast = root.querySelector('[data-qr-toast]');
  var fileInput = root.querySelector('[data-qr-file]');
  var galleryButtons = root.querySelectorAll('[data-qr-gallery], [data-qr-gallery-alt]');

  var strings = {};
  try {
    var stringsNode = document.getElementById('qr-scan-strings');
    strings = stringsNode ? JSON.parse(stringsNode.textContent || '{}') : {};
  } catch (error) {
    strings = {};
  }

  var allowedHosts = [];
  try {
    allowedHosts = JSON.parse(root.getAttribute('data-allowed-hosts') || '[]');
  } catch (error) {
    allowedHosts = [];
  }

  var confirmPath = root.getAttribute('data-confirm-path') || '';
  var mode = root.getAttribute('data-mode') || 'login';

  var stream = null;
  var detector = null;
  var timer = null;
  var canvas = document.createElement('canvas');
  var context = canvas.getContext('2d', { willReadFrequently: true });
  var busy = false;
  var handling = false;
  var devices = [];
  var currentDeviceId = null;
  var lastHintAt = 0;
  var lastHintText = '';

  function tr(key, fallback) {
    return strings[key] || fallback;
  }

  function schedule(delay) {
    if (timer) clearTimeout(timer);
    timer = setTimeout(tick, delay);
  }

  function setStarting(on) {
    starting.hidden = !on;
  }

  function showError(title, text) {
    errorTitle.textContent = title;
    errorText.textContent = text || '';
    errorBox.hidden = false;
    setStarting(false);
  }

  function hideError() {
    errorBox.hidden = true;
  }

  function flash(text) {
    var now = Date.now();
    if (now - lastHintAt < 1800 && text === lastHintText) return;
    lastHintAt = now;
    lastHintText = text;
    toast.textContent = text;
    toast.classList.add('is-visible');
    clearTimeout(flash.timer);
    flash.timer = setTimeout(function () {
      toast.classList.remove('is-visible');
    }, 2200);
  }

  function stop() {
    if (timer) {
      clearTimeout(timer);
      timer = null;
    }
    if (stream) {
      stream.getTracks().forEach(function (track) {
        try {
          track.stop();
        } catch (error) {
          // ignore
        }
      });
      stream = null;
    }
    video.srcObject = null;
    torchBtn.hidden = true;
    torchBtn.classList.remove('is-on');
  }

  function start(deviceId) {
    stop();
    hideError();
    setStarting(true);

    if (!navigator.mediaDevices || typeof navigator.mediaDevices.getUserMedia !== 'function') {
      showError(tr('cameraError', "Couldn't start the camera."), tr('cameraUnsupported', 'This browser does not support camera access.'));
      return;
    }

    var constraints = {
      audio: false,
      video: deviceId
        ? { deviceId: { exact: deviceId }, width: { ideal: 1280 }, height: { ideal: 720 } }
        : { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } }
    };

    navigator.mediaDevices.getUserMedia(constraints).then(function (nextStream) {
      stream = nextStream;
      video.srcObject = nextStream;

      return video.play().catch(function () {
        // 自动播放被拒时，画面仍在，稍后重试
      }).then(function () {
        setStarting(false);
        setupDetector();
        setupTrack();
        return listCameras();
      }).then(function () {
        if (!handling) schedule(140);
      });
    }).catch(function (error) {
      handleCameraError(error);
    });
  }

  function handleCameraError(error) {
    var name = error && error.name ? error.name : '';
    setStarting(false);

    if (name === 'NotAllowedError' || name === 'SecurityError') {
      showError(tr('cameraDenied', 'Camera access is blocked. Allow it in your browser settings.'), '');
      return;
    }
    if (name === 'NotFoundError' || name === 'DevicesNotFoundError') {
      showError(tr('noCamera', 'No camera found.'), '');
      return;
    }
    if (name === 'NotReadableError' || name === 'TrackStartError') {
      showError(tr('cameraBusy', 'The camera is busy in another app.'), '');
      return;
    }
    if (name === 'OverconstrainedError') {
      navigator.mediaDevices.getUserMedia({ audio: false, video: true }).then(function (nextStream) {
        stream = nextStream;
        video.srcObject = nextStream;
        setStarting(false);
        setupDetector();
        setupTrack();
        listCameras();
        schedule(140);
      }).catch(function (retryError) {
        handleCameraError(retryError);
      });
      return;
    }

    showError(tr('cameraError', "Couldn't start the camera."), '');
  }

  function setupDetector() {
    if (!('BarcodeDetector' in window)) {
      detector = null;
      return;
    }
    try {
      detector = new window.BarcodeDetector({ formats: ['qr_code'] });
    } catch (error) {
      detector = null;
    }
  }

  function setupTrack() {
    if (!stream) return;
    var track = stream.getVideoTracks()[0];
    if (!track) return;

    var settings = track.getSettings ? track.getSettings() : {};
    currentDeviceId = settings.deviceId || null;

    var capabilities = track.getCapabilities ? track.getCapabilities() : {};
    if (capabilities && capabilities.torch) {
      torchBtn.hidden = false;
      torchBtn.classList.remove('is-on');
      torchBtn.setAttribute('aria-label', tr('torchOn', 'Turn on the flashlight'));
    } else {
      torchBtn.hidden = true;
    }
  }

  function listCameras() {
    if (!navigator.mediaDevices || typeof navigator.mediaDevices.enumerateDevices !== 'function') {
      switchBtn.hidden = true;
      return Promise.resolve();
    }

    return navigator.mediaDevices.enumerateDevices().then(function (all) {
      devices = all.filter(function (device) {
        return device.kind === 'videoinput';
      });
      switchBtn.hidden = devices.length < 2;
    }).catch(function () {
      switchBtn.hidden = true;
    });
  }

  function tick() {
    timer = null;
    if (handling || !stream) return;
    if (video.readyState < 2) {
      schedule(200);
      return;
    }
    if (busy) {
      schedule(160);
      return;
    }

    busy = true;

    var work;
    if (detector) {
      work = detector.detect(video).then(function (codes) {
        if (codes && codes.length && codes[0].rawValue) {
          return codes[0].rawValue;
        }
        return null;
      }).catch(function () {
        return null;
      });
    } else {
      work = Promise.resolve(readFrame());
    }

    work.then(function (text) {
      busy = false;
      if (text) {
        handle(text);
        return;
      }
      schedule(180);
    }).catch(function () {
      busy = false;
      schedule(240);
    });
  }

  function readFrame() {
    if (!window.jsQR || !video.videoWidth || !video.videoHeight) return null;
    var width = 480;
    var height = Math.max(1, Math.round(width * video.videoHeight / video.videoWidth));
    canvas.width = width;
    canvas.height = height;
    context.drawImage(video, 0, 0, width, height);
    var pixels = context.getImageData(0, 0, width, height);
    var code = window.jsQR(pixels.data, width, height, { inversionAttempts: 'dontInvert' });
    return code && code.data ? code.data : null;
  }

  function normalize(text) {
    var raw = String(text || '').trim();
    if (raw === '') return null;

    var url;
    if (raw.charAt(0) === '/') {
      url = window.location.origin + raw;
    } else if (raw.indexOf('//') === 0) {
      url = window.location.protocol + raw;
    } else if (/^https?:\/\//i.test(raw)) {
      url = raw;
    } else {
      return null;
    }

    try {
      return new URL(url);
    } catch (error) {
      return null;
    }
  }

  function handle(text) {
    if (handling) return;

    var parsed = normalize(text);
    if (!parsed) {
      flash(tr('notLogin', "This isn't a sign-in QR code"));
      return;
    }

    var host = parsed.hostname.toLowerCase();
    if (allowedHosts.indexOf(host) === -1) {
      flash(tr('otherSite', 'This QR code belongs to another site'));
      return;
    }

    var isConfirmPath = parsed.pathname === confirmPath
      || parsed.pathname === '/special/qr-login/confirm';
    if (mode === 'login' && !isConfirmPath) {
      flash(tr('notLogin', "This isn't a sign-in QR code"));
      return;
    }

    if (mode !== 'login' && parsed.protocol !== 'http:' && parsed.protocol !== 'https:') {
      flash(tr('notLogin', "This isn't a sign-in QR code"));
      return;
    }

    if (window.location.protocol === 'https:' && parsed.protocol === 'http:') {
      parsed.protocol = 'https:';
    }

    handling = true;
    stop();
    if (navigator.vibrate) {
      try {
        navigator.vibrate(50);
      } catch (error) {
        // ignore
      }
    }
    window.location.href = parsed.href;
  }

  function scanPhoto(file) {
    if (!file) return;
    hideError();
    setStarting(true);
    flash(tr('readingPhoto', 'Reading the photo…'));

    var finish = function (text) {
      setStarting(false);
      if (text) {
        handle(text);
      } else {
        flash(tr('photoError', "Couldn't read a QR code from that photo."));
        if (!stream) setStarting(false);
      }
    };

    var readWithJsQr = function (image) {
      if (!window.jsQR) {
        finish(null);
        return;
      }
      var max = 1200;
      var scale = Math.min(1, max / Math.max(image.width, image.height));
      var width = Math.max(1, Math.round(image.width * scale));
      var height = Math.max(1, Math.round(image.height * scale));
      canvas.width = width;
      canvas.height = height;
      context.drawImage(image, 0, 0, width, height);
      var pixels = context.getImageData(0, 0, width, height);
      var code = window.jsQR(pixels.data, width, height, { inversionAttempts: 'attemptBoth' });
      finish(code && code.data ? code.data : null);
    };

    if (detector && typeof createImageBitmap === 'function') {
      createImageBitmap(file).then(function (bitmap) {
        return detector.detect(bitmap).then(function (codes) {
          bitmap.close();
          if (codes && codes.length && codes[0].rawValue) {
            finish(codes[0].rawValue);
            return;
          }
          var image = new Image();
          image.onload = function () {
            readWithJsQr(image);
          };
          image.onerror = function () {
            finish(null);
          };
          image.src = URL.createObjectURL(file);
        });
      }).catch(function () {
        finish(null);
      });
      return;
    }

    var image = new Image();
    image.onload = function () {
      readWithJsQr(image);
    };
    image.onerror = function () {
      finish(null);
    };
    image.src = URL.createObjectURL(file);
  }

  retryBtn.addEventListener('click', function () {
    start(currentDeviceId || undefined);
  });

  switchBtn.addEventListener('click', function () {
    if (devices.length < 2) return;
    var index = 0;
    for (var i = 0; i < devices.length; i += 1) {
      if (devices[i].deviceId === currentDeviceId) {
        index = i;
        break;
      }
    }
    index = (index + 1) % devices.length;
    start(devices[index].deviceId);
  });

  torchBtn.addEventListener('click', function () {
    if (!stream) return;
    var track = stream.getVideoTracks()[0];
    if (!track || !track.applyConstraints) return;
    var next = !torchBtn.classList.contains('is-on');
    track.applyConstraints({ advanced: [{ torch: next }] }).then(function () {
      torchBtn.classList.toggle('is-on', next);
      torchBtn.setAttribute('aria-label', next ? tr('torchOff', 'Turn off the flashlight') : tr('torchOn', 'Turn on the flashlight'));
    }).catch(function () {
      // 有些机型只在录视频时支持手电筒，失败就保持原状
    });
  });

  function closePage() {
    if (window.history.length > 1) {
      window.history.back();
    } else {
      window.location.href = '/dashboard';
    }
  }

  closeBtn.addEventListener('click', closePage);

  galleryButtons.forEach(function (button) {
    button.addEventListener('click', function () {
      fileInput.click();
    });
  });

  fileInput.addEventListener('change', function () {
    var file = fileInput.files && fileInput.files[0];
    fileInput.value = '';
    if (file) scanPhoto(file);
  });

  document.addEventListener('visibilitychange', function () {
    if (document.hidden) {
      stop();
      return;
    }
    if (!handling && errorBox.hidden) {
      start(currentDeviceId || undefined);
    }
  });

  window.addEventListener('pagehide', stop);

  start();
})();
