/* TV Slideshow client: simple queue (current, pending, shown), 4s polling, Ken Burns fade. */
(function () {
  'use strict';

  var stage = document.getElementById('tv-stage');
  if (!stage) {
    return;
  }

  var pollUrl = stage.getAttribute('data-poll-url');
  var pollMs = parseInt(stage.getAttribute('data-poll-ms') || '4000', 10);
  var secondsPerPhoto = parseInt(stage.getAttribute('data-seconds') || '6', 10);

  var bgEl = document.getElementById('tv-bg');
  var photoWrap = document.getElementById('tv-photo-wrap');
  var photoEl = document.getElementById('tv-photo');
  var captionEl = document.getElementById('tv-caption');
  var waitingEl = document.getElementById('tv-waiting');
  var waitingMsg = document.getElementById('tv-waiting-msg');
  var fsBtn = document.getElementById('tv-fullscreen-btn');

  // Queue state in memory
  var eligible = [];      // Latest eligible list from server (newest-first)
  var current = null;     // Currently displayed item
  var pending = [];       // Items not yet shown this round
  var shown = [];         // IDs shown this round
  var advanceTimer = null;

  function findById(list, id) {
    for (var i = 0; i < list.length; i++) {
      if (list[i].id === id) {
        return list[i];
      }
    }
    return null;
  }

  function hasId(list, id) {
    return findById(list, id) !== null;
  }

  function showWaiting(eventStatus) {
    if (advanceTimer) {
      clearTimeout(advanceTimer);
      advanceTimer = null;
    }
    current = null;
    photoWrap.classList.add('hidden');
    captionEl.classList.add('hidden');
    bgEl.style.backgroundImage = '';
    waitingEl.classList.remove('hidden');
    waitingMsg.textContent = eventStatus === 'closed'
      ? 'This event has ended. Thanks for sharing!'
      : 'Scan to share your photos on this screen';
  }

  function displayItem(item) {
    current = item;
    waitingEl.classList.add('hidden');
    photoWrap.classList.remove('hidden');

    // Restart CSS fade + Ken Burns animation cleanly
    photoEl.classList.remove('is-playing');
    void photoEl.offsetWidth;
    photoEl.src = item.url;
    photoEl.classList.add('is-playing');

    bgEl.style.backgroundImage = 'url("' + item.url.replace(/"/g, '%22') + '")';

    if (item.display_name) {
      captionEl.textContent = item.display_name;
      captionEl.classList.remove('hidden');
    } else {
      captionEl.classList.add('hidden');
    }

    if (advanceTimer) {
      clearTimeout(advanceTimer);
    }
    advanceTimer = setTimeout(advanceNext, secondsPerPhoto * 1000);
  }

  function advanceNext() {
    if (current !== null && shown.indexOf(current.id) === -1) {
      shown.push(current.id);
    }

    if (pending.length === 0) {
      if (eligible.length === 0) {
        showWaiting('live');
        return;
      }
      // Start a new round: eligible newest-first minus current (unless only 1 photo)
      var currentId = current ? current.id : null;
      pending = eligible.filter(function (item) {
        return eligible.length === 1 || item.id !== currentId;
      });
      shown = [];
    }

    var nextItem = pending.shift();
    if (!nextItem) {
      showWaiting('live');
      return;
    }
    displayItem(nextItem);
  }

  function applyPoll(data) {
    if (typeof data.seconds_per_photo === 'number' && data.seconds_per_photo >= 2) {
      secondsPerPhoto = data.seconds_per_photo;
    }

    var serverItems = Array.isArray(data.items) ? data.items : [];
    eligible = serverItems;

    if (serverItems.length === 0) {
      pending = [];
      shown = [];
      showWaiting(data.event_status || 'live');
      return;
    }

    var serverIdSet = {};
    for (var i = 0; i < serverItems.length; i++) {
      serverIdSet[serverItems[i].id] = true;
    }

    // Remove disappeared IDs from pending and shown
    pending = pending.filter(function (item) {
      return !!serverIdSet[item.id];
    });
    shown = shown.filter(function (id) {
      return !!serverIdSet[id];
    });

    // Put newly eligible IDs at the FRONT of pending (oldest-new pushed first so newest ends up first)
    var newItems = [];
    for (var j = 0; j < serverItems.length; j++) {
      var candidate = serverItems[j];
      var isCurrent = current && current.id === candidate.id;
      var inPending = hasId(pending, candidate.id);
      var inShown = shown.indexOf(candidate.id) !== -1;
      if (!isCurrent && !inPending && !inShown) {
        newItems.push(candidate);
      }
    }
    if (newItems.length > 0) {
      pending = newItems.concat(pending);
    }

    // If current photo disappeared (withdrawn or removed), stop it immediately
    if (current !== null && !serverIdSet[current.id]) {
      current = null;
      advanceNext();
      return;
    }

    // If we were waiting and photos arrived, start immediately
    if (current === null) {
      advanceNext();
    }
  }

  function poll() {
    fetch(pollUrl, { cache: 'no-store' })
      .then(function (resp) {
        if (!resp.ok) {
          throw new Error('HTTP ' + resp.status);
        }
        return resp.json();
      })
      .then(function (data) {
        applyPoll(data);
      })
      .catch(function () {
        // Network error: keep playing what we have and retry on next interval
      });
  }

  if (fsBtn) {
    fsBtn.addEventListener('click', function () {
      if (!document.fullscreenElement) {
        stage.requestFullscreen && stage.requestFullscreen().catch(function () {});
      } else {
        document.exitFullscreen && document.exitFullscreen().catch(function () {});
      }
    });
  }

  poll();
  setInterval(poll, pollMs);
})();
