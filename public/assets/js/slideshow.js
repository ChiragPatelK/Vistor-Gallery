/*
  The slideshow display client (ARCHITECTURE.md section 7, assumptions S1 to S12, F1 to F4).

  PHP (src/display.php, process_display_poll) decides the playlist, the priority queue, the turns
  and the timing. This script only:
    - polls display.php every few seconds with what it has played since the last poll,
    - shows the items it is given, for the "hold" seconds each one carries,
    - reports back what actually played (or failed) so the server can heal a broken photo,
    - runs the circular gallery animation and the effects-level fallback (F3, F4).

  No framework, no WebGL: CSS 3D transforms plus this file.
*/
(function () {
  'use strict';

  var POLL_URL = 'display.php';
  var DISPLAY_ID_KEY = 'vps_display_id';

  var stage = document.getElementById('stage');
  var galleryEl = document.getElementById('gallery');
  var bgBlurEl = document.getElementById('bg-blur');
  var namecardEl = document.getElementById('namecard');
  var captionEl = document.getElementById('caption');
  var emptyStateEl = document.getElementById('empty-state');
  var cornerQrEl = document.getElementById('corner-qr');
  var startOverlay = document.getElementById('start-overlay');

  var cardEls = {};
  Array.prototype.forEach.call(galleryEl.querySelectorAll('.gcard'), function (el) {
    cardEls[el.getAttribute('data-pos')] = el;
  });

  // ---------------------------------------------------------------------
  // Display identity: one random id per browser, kept across reloads so the
  // server recognises this screen and resumes its own place in the playlist.
  // ---------------------------------------------------------------------
  function getOrCreateDisplayId() {
    var id = null;
    try {
      id = localStorage.getItem(DISPLAY_ID_KEY);
    } catch (error) {
      id = null;
    }
    if (!id || !/^[a-f0-9]{32}$/.test(id)) {
      var bytes = new Uint8Array(16);
      (window.crypto || window.msCrypto).getRandomValues(bytes);
      id = Array.prototype.map.call(bytes, function (b) {
        return b.toString(16).padStart(2, '0');
      }).join('');
      try {
        localStorage.setItem(DISPLAY_ID_KEY, id);
      } catch (error) {
        // No localStorage (private browsing): the id just will not survive a reload.
      }
    }
    return id;
  }

  var displayId = getOrCreateDisplayId();

  // ---------------------------------------------------------------------
  // State
  // ---------------------------------------------------------------------
  var queue = [];          // upcoming items, as returned by the server (right after the current one)
  var history = [];        // the last two items shown, most recent first (for the side cards)
  var current = null;      // the item on screen now
  var currentStartedAt = null; // performance.now() when `current` started its still time
  var advanceTimer = null;
  var pendingAcks = new Map(); // token -> { outcome: 'played'|'failed', shown_ms }
  var pollSeconds = 5;
  var glideSeconds = 1;
  var serverEffects = 'auto';
  var autoLevel = 'full';  // the auto-computed level while serverEffects === 'auto' (F3, F4)
  var measuringFrameRate = false;
  var pollTimer = null;
  var polling = false;

  // ---------------------------------------------------------------------
  // Rendering
  // ---------------------------------------------------------------------
  function renderCard(el, item) {
    el.classList.remove('is-card');
    el.textContent = '';
    el.style.backgroundImage = '';
    el.style.visibility = item ? 'visible' : 'hidden';
    if (!item) {
      return;
    }
    if (item.kind === 'card') {
      el.classList.add('is-card');
      el.textContent = item.name || '';
    } else {
      el.style.backgroundImage = 'url(' + item.url + ')';
    }
  }

  function render() {
    renderCard(cardEls['-2'], history[1] || null);
    renderCard(cardEls['-1'], history[0] || null);
    renderCard(cardEls['1'], queue[0] || null);
    renderCard(cardEls['2'], queue[1] || null);

    if (current && current.kind === 'card') {
      cardEls['0'].style.opacity = '0';
      namecardEl.hidden = false;
      namecardEl.textContent = '';
      var span = document.createElement('span');
      span.textContent = current.name || '';
      namecardEl.appendChild(span);
    } else {
      namecardEl.hidden = true;
      renderCard(cardEls['0'], current);
      cardEls['0'].style.opacity = current ? '' : '0';
    }

    if (current && current.kind === 'photo') {
      bgBlurEl.style.backgroundImage = 'url(' + current.url + ')';
    }

    if (current && current.kind === 'photo' && (current.caption || current.highlight)) {
      captionEl.hidden = false;
      captionEl.textContent = '';
      if (current.highlight) {
        var badge = document.createElement('span');
        badge.className = 'badge-new';
        badge.textContent = 'New';
        captionEl.appendChild(badge);
      }
      captionEl.appendChild(document.createTextNode(current.name || ''));
    } else {
      captionEl.hidden = true;
    }
  }

  function toggleEmptyState(isEmpty) {
    emptyStateEl.hidden = !isEmpty;
    galleryEl.style.visibility = isEmpty ? 'hidden' : 'visible';
    cornerQrEl.style.visibility = isEmpty ? 'hidden' : 'visible';
  }

  // ---------------------------------------------------------------------
  // Effects level (F1 to F4): a quick frame-rate check, run only in Auto mode
  // and only while cards are moving. It only ever steps down, never back up.
  // ---------------------------------------------------------------------
  function applyEffectsSetting() {
    stage.dataset.effects = serverEffects === 'auto' ? autoLevel : serverEffects;
  }

  function maybeMeasureFrameRate() {
    if (serverEffects !== 'auto' || measuringFrameRate || autoLevel === 'light') {
      return;
    }
    measuringFrameRate = true;
    var frames = 0;
    var start = performance.now();
    function tick(now) {
      frames++;
      if (now - start < 1000) {
        requestAnimationFrame(tick);
        return;
      }
      var fps = frames / ((now - start) / 1000);
      if (fps < 40) {
        autoLevel = autoLevel === 'full' ? 'reduced' : 'light';
        applyEffectsSetting();
      }
      measuringFrameRate = false;
    }
    requestAnimationFrame(tick);
  }

  // ---------------------------------------------------------------------
  // Playback: advance through `current` and `queue` on a local timer. The
  // server only supplies what to play and for how long; it is never asked to
  // keep real-time pace with the screen.
  // ---------------------------------------------------------------------
  function preloadAndWatchForFailure(item) {
    if (item.kind !== 'photo') {
      return;
    }
    var probe = new Image();
    probe.onerror = function () {
      if (current === item) {
        failCurrentAndAdvance();
      }
    };
    probe.src = item.url;
  }

  function scheduleAdvance(holdSeconds) {
    if (advanceTimer) {
      clearTimeout(advanceTimer);
    }
    advanceTimer = setTimeout(onHoldElapsed, Math.max(0, holdSeconds) * 1000);
  }

  function pushHistoryAndClearCurrent(outcome, shownMs) {
    if (current) {
      pendingAcks.set(current.token, { outcome: outcome, shown_ms: shownMs });
      history.unshift(current);
      history = history.slice(0, 2);
    }
    current = null;
    currentStartedAt = null;
  }

  function onHoldElapsed() {
    var shownMs = currentStartedAt === null ? 0 : performance.now() - currentStartedAt;
    pushHistoryAndClearCurrent('played', shownMs);
    advanceFromQueueIfIdle();
  }

  function failCurrentAndAdvance() {
    if (advanceTimer) {
      clearTimeout(advanceTimer);
      advanceTimer = null;
    }
    pushHistoryAndClearCurrent('failed', 0);
    advanceFromQueueIfIdle();
  }

  function advanceFromQueueIfIdle() {
    if (current !== null) {
      render();
      return;
    }
    if (queue.length === 0) {
      render();
      return;
    }
    current = queue.shift();
    currentStartedAt = performance.now();
    render();
    maybeMeasureFrameRate();
    preloadAndWatchForFailure(current);
    scheduleAdvance(current.hold != null ? current.hold : 4);
  }

  // ---------------------------------------------------------------------
  // Polling
  // ---------------------------------------------------------------------
  function buildRequestBody() {
    var acks = [];
    pendingAcks.forEach(function (data, token) {
      acks.push({ token: token, outcome: data.outcome, shown_ms: data.shown_ms });
    });
    var body = { display_id: displayId, acks: acks };
    if (current) {
      body.now = { token: current.token, elapsed_ms: performance.now() - currentStartedAt };
    }
    return body;
  }

  function scheduleNextPoll() {
    if (pollTimer) {
      clearTimeout(pollTimer);
    }
    pollTimer = setTimeout(poll, pollSeconds * 1000);
  }

  function poll() {
    if (polling) {
      scheduleNextPoll();
      return;
    }
    polling = true;

    fetch(POLL_URL, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(buildRequestBody())
    })
      .then(function (response) {
        return response.json();
      })
      .then(function (data) {
        polling = false;
        if (!data || data.ok !== true) {
          scheduleNextPoll();
          return;
        }

        (data.ack || []).forEach(function (token) {
          pendingAcks.delete(token);
        });
        (data.dropped || []).forEach(function (token) {
          pendingAcks.delete(token);
        });
        // Tokens in data.held stay in pendingAcks and are resent on the next poll.

        pollSeconds = data.poll || 5;
        glideSeconds = data.glide || 1;
        serverEffects = data.effects || 'auto';
        applyEffectsSetting();

        if (data.resync) {
          if (advanceTimer) {
            clearTimeout(advanceTimer);
            advanceTimer = null;
          }
          current = null;
          currentStartedAt = null;
          history = [];
          pendingAcks.clear();
        }

        queue = (data.items || []).slice();
        toggleEmptyState(!!data.empty);
        advanceFromQueueIfIdle();
        scheduleNextPoll();
      })
      .catch(function () {
        polling = false;
        scheduleNextPoll();
      });
  }

  // ---------------------------------------------------------------------
  // Fullscreen needs one user gesture (S12). Polling and playback start
  // right away either way, so the slideshow still works in a plain window.
  // ---------------------------------------------------------------------
  startOverlay.addEventListener('click', function () {
    startOverlay.classList.add('hidden');
    var el = document.documentElement;
    var request = el.requestFullscreen || el.webkitRequestFullscreen || el.msRequestFullscreen;
    if (request) {
      request.call(el).catch(function () {
        // Fullscreen can be refused (for example, no user gesture reached the browser). The
        // slideshow keeps playing in the window either way.
      });
    }
  });

  applyEffectsSetting();
  poll();
})();
