/* Upload page UI: tabs, drag-and-drop, thumbnail previews, client validation, XHR progress. */
(function () {
  'use strict';

  // Tab switching
  var tabButtons = document.querySelectorAll('.tab-btn');
  var tabPanels = document.querySelectorAll('.tab-panel');
  tabButtons.forEach(function (btn) {
    btn.addEventListener('click', function () {
      var targetId = btn.getAttribute('data-tab');
      tabButtons.forEach(function (b) {
        b.classList.remove('active');
        b.setAttribute('aria-selected', 'false');
      });
      tabPanels.forEach(function (p) {
        p.classList.remove('active');
      });
      btn.classList.add('active');
      btn.setAttribute('aria-selected', 'true');
      var panel = document.getElementById(targetId);
      if (panel) {
        panel.classList.add('active');
      }
    });
  });

  var form = document.getElementById('upload-form');
  if (!form) {
    return;
  }

  var maxFiles = parseInt(form.getAttribute('data-max-files') || '5', 10);
  var maxBytes = parseInt(form.getAttribute('data-max-bytes') || '5242880', 10);
  var fileInput = document.getElementById('photo-input');
  var dropZone = document.getElementById('drop-zone');
  var previewGrid = document.getElementById('preview-grid');
  var errorBox = document.getElementById('upload-error');
  var progressWrap = document.getElementById('upload-progress-wrap');
  var progressBar = document.getElementById('upload-progress-bar');
  var progressText = document.getElementById('upload-progress-text');
  var submitBtn = document.getElementById('upload-submit');
  var consentBox = document.getElementById('upload-consent');

  var selectedFiles = [];

  function showError(msg) {
    if (!msg) {
      errorBox.classList.add('hidden');
      errorBox.textContent = '';
    } else {
      errorBox.textContent = msg;
      errorBox.classList.remove('hidden');
    }
  }

  function addFiles(fileList) {
    showError('');
    var incoming = Array.prototype.slice.call(fileList || []);
    for (var i = 0; i < incoming.length; i++) {
      var f = incoming[i];
      if (selectedFiles.length >= maxFiles) {
        showError('You can select at most ' + maxFiles + ' photos at once.');
        break;
      }
      if (f.size > maxBytes) {
        showError(f.name + ' is larger than 5 MB.');
        continue;
      }
      if (!/^image\/(jpeg|png|webp)$/i.test(f.type)) {
        showError(f.name + ' is not a JPG, PNG, or WebP image.');
        continue;
      }
      selectedFiles.push(f);
    }
    renderPreviews();
  }

  function renderPreviews() {
    previewGrid.innerHTML = '';
    selectedFiles.forEach(function (file, index) {
      var item = document.createElement('div');
      item.className = 'preview-item';

      var img = document.createElement('img');
      img.alt = file.name;
      var reader = new FileReader();
      reader.onload = function (ev) {
        img.src = ev.target.result;
      };
      reader.readAsDataURL(file);

      var removeBtn = document.createElement('button');
      removeBtn.type = 'button';
      removeBtn.className = 'preview-remove';
      removeBtn.setAttribute('aria-label', 'Remove ' + file.name);
      removeBtn.textContent = '×';
      removeBtn.addEventListener('click', function () {
        selectedFiles.splice(index, 1);
        renderPreviews();
      });

      item.appendChild(img);
      item.appendChild(removeBtn);
      previewGrid.appendChild(item);
    });
  }

  fileInput.addEventListener('change', function () {
    addFiles(fileInput.files);
    fileInput.value = '';
  });

  ['dragenter', 'dragover'].forEach(function (evtName) {
    dropZone.addEventListener(evtName, function (e) {
      e.preventDefault();
      dropZone.classList.add('drag-over');
    });
  });

  ['dragleave', 'drop'].forEach(function (evtName) {
    dropZone.addEventListener(evtName, function (e) {
      e.preventDefault();
      dropZone.classList.remove('drag-over');
    });
  });

  dropZone.addEventListener('drop', function (e) {
    if (e.dataTransfer && e.dataTransfer.files) {
      addFiles(e.dataTransfer.files);
    }
  });

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    showError('');

    if (selectedFiles.length === 0) {
      showError('Please choose at least one photo.');
      return;
    }
    if (!consentBox.checked) {
      showError('Please tick the consent checkbox first.');
      return;
    }

    var formData = new FormData(form);
    formData.delete('photos[]');
    selectedFiles.forEach(function (file) {
      formData.append('photos[]', file, file.name);
    });

    submitBtn.disabled = true;
    submitBtn.textContent = 'Uploading...';
    progressWrap.classList.remove('hidden');
    progressBar.style.width = '0%';
    progressText.textContent = 'Uploading... 0%';

    var xhr = new XMLHttpRequest();
    xhr.open('POST', form.action, true);
    xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');

    xhr.upload.onprogress = function (ev) {
      if (ev.lengthComputable) {
        var pct = Math.round((ev.loaded / ev.total) * 100);
        progressBar.style.width = pct + '%';
        progressText.textContent = pct < 100 ? 'Uploading... ' + pct + '%' : 'Processing photos...';
      }
    };

    xhr.onload = function () {
      try {
        var res = JSON.parse(xhr.responseText);
        if (res.ok && res.redirect) {
          window.location.href = res.redirect;
          return;
        }
        showError(res.error || 'Upload failed.');
      } catch (err) {
        showError('Unexpected server response.');
      }
      submitBtn.disabled = false;
      submitBtn.textContent = 'Upload photos';
      progressWrap.classList.add('hidden');
    };

    xhr.onerror = function () {
      showError('Network error. Please try again.');
      submitBtn.disabled = false;
      submitBtn.textContent = 'Upload photos';
      progressWrap.classList.add('hidden');
    };

    xhr.send(formData);
  });
})();
