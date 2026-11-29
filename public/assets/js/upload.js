/*
  Upload page behaviour (plain JavaScript, no libraries).
  - shows a preview of the chosen photos
  - checks type, size and count for quick feedback (the server checks everything again)
  - sends the upload in the background and shows a progress bar
  Without JavaScript the form still works as a normal form post.
*/
(function () {
  'use strict';

  var form = document.getElementById('upload-form');
  if (!form) {
    return;
  }

  var input = form.querySelector('input[type="file"]');
  var list = document.getElementById('selected-files');
  var messages = document.getElementById('upload-messages');
  var progress = document.getElementById('upload-progress');
  var bar = progress.querySelector('.progress-bar');
  var progressText = progress.querySelector('.progress-text');
  var submit = form.querySelector('button[type="submit"]');

  var maxFiles = parseInt(form.dataset.maxFiles, 10);
  var maxBytes = parseInt(form.dataset.maxBytes, 10);
  var room = parseInt(form.dataset.room, 10);
  var allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
  var previewUrls = [];
  var sending = false;

  function formatSize(bytes) {
    if (bytes >= 1024 * 1024) {
      return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
    }
    return Math.max(1, Math.round(bytes / 1024)) + ' KB';
  }

  function showMessage(type, lines) {
    messages.textContent = '';
    if (!lines || lines.length === 0) {
      return;
    }

    var box = document.createElement('div');
    box.className = 'notice notice-' + type;
    box.setAttribute('role', type === 'error' ? 'alert' : 'status');

    var content = document.createElement('div');
    lines.forEach(function (line) {
      var paragraph = document.createElement('p');
      paragraph.style.margin = '0 0 0.25rem';
      paragraph.textContent = line;
      content.appendChild(paragraph);
    });

    box.appendChild(content);
    messages.appendChild(box);
  }

  function problemFor(file) {
    if (allowedTypes.indexOf(file.type) === -1) {
      return 'Not a JPG, PNG or WebP image';
    }
    if (file.size > maxBytes) {
      return 'Larger than ' + formatSize(maxBytes);
    }
    return '';
  }

  function clearPreviews() {
    previewUrls.forEach(function (url) {
      URL.revokeObjectURL(url);
    });
    previewUrls = [];
    list.textContent = '';
  }

  function summaryProblems(files) {
    var problems = [];
    if (files.length > maxFiles) {
      problems.push('You can upload at most ' + maxFiles + ' photos at a time.');
    }
    if (files.length > room) {
      problems.push('You only have room for ' + room + ' more photo' + (room === 1 ? '' : 's') + '.');
    }
    return problems;
  }

  function renderSelection() {
    clearPreviews();
    var files = Array.prototype.slice.call(input.files || []);
    var anyProblem = false;

    files.forEach(function (file) {
      var item = document.createElement('li');
      item.className = 'file-item';

      var problem = problemFor(file);
      if (problem) {
        item.classList.add('has-problem');
        anyProblem = true;
      } else {
        var image = document.createElement('img');
        var url = URL.createObjectURL(file);
        previewUrls.push(url);
        image.src = url;
        image.alt = '';
        item.appendChild(image);
      }

      var name = document.createElement('span');
      name.className = 'file-name';
      name.textContent = file.name + ' (' + formatSize(file.size) + ')';
      item.appendChild(name);

      if (problem) {
        var note = document.createElement('span');
        note.className = 'file-problem';
        note.textContent = problem;
        item.appendChild(note);
      }

      list.appendChild(item);
    });

    var summary = summaryProblems(files);
    if (summary.length > 0) {
      anyProblem = true;
    }

    showMessage('error', summary);
    return !anyProblem;
  }

  input.addEventListener('change', renderSelection);

  form.addEventListener('submit', function (event) {
    if (sending) {
      event.preventDefault();
      return;
    }

    // Quick checks first. If they fail, stop here and let the person fix the selection.
    if (!renderSelection()) {
      event.preventDefault();
      return;
    }

    // Without these browser features, fall back to the normal form post.
    if (!window.FormData || !window.XMLHttpRequest) {
      return;
    }

    event.preventDefault();
    sending = true;
    submit.disabled = true;
    showMessage('info', []);
    progress.hidden = false;
    bar.style.width = '0%';
    bar.setAttribute('aria-valuenow', '0');
    progressText.textContent = 'Uploading…';

    var request = new XMLHttpRequest();
    request.open('POST', 'upload.php');
    request.setRequestHeader('X-Requested-With', 'XMLHttpRequest');

    request.upload.addEventListener('progress', function (progressEvent) {
      if (progressEvent.lengthComputable) {
        var percent = Math.round((progressEvent.loaded / progressEvent.total) * 100);
        bar.style.width = percent + '%';
        bar.setAttribute('aria-valuenow', String(percent));
        progressText.textContent = percent < 100 ? 'Uploading… ' + percent + '%' : 'Processing your photos…';
      }
    });

    request.addEventListener('load', function () {
      var data = null;
      try {
        data = JSON.parse(request.responseText);
      } catch (error) {
        data = null;
      }

      sending = false;

      if (data && data.ok) {
        bar.style.width = '100%';
        progressText.textContent = 'Done!';
        showMessage('success', [data.message]);
        window.location.href = data.redirect || 'my-photos.php';
        return;
      }

      progress.hidden = true;
      submit.disabled = false;
      showMessage('error', data && data.errors ? data.errors : ['Something went wrong. Please try again.']);
    });

    request.addEventListener('error', function () {
      sending = false;
      progress.hidden = true;
      submit.disabled = false;
      showMessage('error', ['The upload could not be sent. Check your connection and try again.']);
    });

    request.send(new FormData(form));
  });
})();
