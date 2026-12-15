/* Rich Mount ERP — styled upload area for every <input type="file">.
   Port of enhanceFileInput() from the prototype's core.js; styles live in style.css (.file-drop / .fd-*).
   Add data-plain to an input to opt out. */
(function () {
  'use strict';

  var esc = function (s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  };
  var icon = function (name, cls) {
    return '<svg class="' + (cls || 'ic') + '" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-' + name + '"/></svg>';
  };
  var fmtSize = function (b) {
    return b < 1024 ? b + ' B' : b < 1048576 ? Math.round(b / 1024) + ' KB' : (b / 1048576).toFixed(1) + ' MB';
  };

  // one shared popup previews a file: a picked File before it is uploaded, or a saved one by URL
  // (window.openFilePreview, or any element with data-file-preview + data-url / data-name / data-size).
  // Images and PDFs show inline; other types (DWG, XLSX, DOCX...) cannot render in a browser, so the popup offers a download
  var preview = null;
  var previewUrl = null;
  function closePreview() {
    if (!preview) return;
    preview.style.display = 'none';
    preview.querySelector('.fd-preview-body').innerHTML = '';
    if (previewUrl) { URL.revokeObjectURL(previewUrl); previewUrl = null; }
  }
  function openPreview(file) {
    var isFile = typeof File !== 'undefined' && file instanceof File;
    if (!preview) {
      preview = document.createElement('div');
      preview.className = 'modal-wrap fd-preview-wrap';
      preview.innerHTML = '<div class="modal fd-preview" role="dialog" aria-modal="true" aria-labelledby="fdPreviewTitle">' +
        '<div class="modal-head"><div><h3 id="fdPreviewTitle"></h3><p class="sub fd-preview-size"></p></div>' +
        '<div class="fd-preview-actions"><a class="btn btn-soft btn-sm fd-preview-open" target="_blank" rel="noopener">' + icon('share', 'ic sm') + 'Open in new tab</a>' +
        '<button type="button" class="icon-btn" data-fd-close aria-label="Close">' + icon('x') + '</button></div></div>' +
        '<div class="modal-body fd-preview-body"></div></div>';
      preview.addEventListener('click', function (e) {
        if (e.target === preview || e.target.closest('[data-fd-close]')) closePreview();
      });
      document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && preview.style.display !== 'none') { e.stopPropagation(); closePreview(); }
      }, true);
      document.body.appendChild(preview);
    }
    if (previewUrl) { URL.revokeObjectURL(previewUrl); previewUrl = null; }
    var url = isFile ? (previewUrl = URL.createObjectURL(file)) : file.url;
    var name = file.name || String(url).split('/').pop().split('?')[0];
    var size = Number(file.size) || 0;
    var type = (isFile && file.type) || '';
    var ext = (name.split('.').pop() || '').toLowerCase();
    var isImage = type.indexOf('image/') === 0 || ['png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp', 'svg'].indexOf(ext) !== -1;
    var isPdf = type === 'application/pdf' || ext === 'pdf';
    var body = preview.querySelector('.fd-preview-body');
    preview.querySelector('#fdPreviewTitle').textContent = name;
    preview.querySelector('.fd-preview-size').textContent = size ? fmtSize(size) : '';
    var open = preview.querySelector('.fd-preview-open');
    open.href = url;
    if (isImage) {
      body.innerHTML = '<img src="' + esc(url) + '" alt="' + esc(name) + '">';
    } else if (isPdf) {
      body.innerHTML = '<iframe src="' + esc(url) + '" title="' + esc(name) + '"></iframe>';
    } else {
      body.innerHTML = '<div class="fd-preview-none">' + icon('file-text') + '<strong>Preview not available</strong>' +
        '<span>This file type can\'t be shown in the browser.</span>' +
        '<a class="btn btn-primary btn-sm" href="' + esc(url) + '" download="' + esc(name) + '">' + icon('download', 'ic sm') + 'Download to view</a></div>';
    }
    preview.style.display = 'flex';
  }

  function enhanceFileInput(input) {
    if (input.dataset.enhanced) return;
    input.dataset.enhanced = '1';
    var types = (input.accept || '').split(',').map(function (t) { return t.trim(); }).filter(Boolean)
      .map(function (t) { return t === 'image/*' ? 'Images' : t.replace(/^\./, '').toUpperCase(); }).join(', ');
    var box = document.createElement('div');
    box.className = 'file-drop';
    box.innerHTML = '<span class="fd-icon">' + icon('upload') + '</span><span class="fd-text"><span><strong>Click to upload</strong> or drag &amp; drop</span><small>' +
      esc(types || 'Any file type') + (input.multiple ? ' · multiple files allowed' : '') + '</small></span>';
    var list = document.createElement('ul');
    list.className = 'fd-list';
    input.parentNode.insertBefore(box, input);
    box.appendChild(input);
    box.after(list);

    // data-accumulate on a multiple input: each pick or drop adds to the files already chosen, and each file
    // can be removed on its own. Without it, a new pick replaces the list (as pages that upload on pick expect).
    var accumulate = input.multiple && input.hasAttribute('data-accumulate') && typeof DataTransfer === 'function';
    var kept = [];
    var keyOf = function (f) { return f.name + '|' + f.size + '|' + f.lastModified; };
    var applyKept = function () {
      var dt = new DataTransfer();
      kept.forEach(function (f) { dt.items.add(f); });
      input.files = dt.files;
    };

    var paint = function () {
      var files = Array.prototype.slice.call(input.files || []);
      list.innerHTML = files.map(function (f, i) {
        return '<li>' + icon('file-text', 'ic sm') + '<span class="fd-name" data-fd-view="' + i + '" title="View ' + esc(f.name) + '">' + esc(f.name) + '</span><small>' + fmtSize(f.size) + '</small>' +
          '<button type="button" class="fd-view" data-fd-view="' + i + '" title="View" aria-label="View ' + esc(f.name) + '">' + icon('eye', 'ic xs') + '</button>' +
          (accumulate ? '<button type="button" class="fd-remove" data-fd-remove="' + i + '" title="Remove" aria-label="Remove ' + esc(f.name) + '">' + icon('x', 'ic xs') + '</button>' : '') + '</li>';
      }).join('') + (files.length ? '<li class="fd-clear">' + (accumulate && files.length > 1 ? '<small>' + files.length + ' files</small>' : '') +
        '<button type="button" class="link-btn">' + icon('x', 'ic xs') + 'Clear</button></li>' : '');
      box.classList.toggle('has-files', files.length > 0);
    };
    if (accumulate) {
      input.addEventListener('change', function () {
        var seen = {};
        kept.forEach(function (f) { seen[keyOf(f)] = true; });
        Array.prototype.forEach.call(input.files || [], function (f) {
          if (!seen[keyOf(f)]) { seen[keyOf(f)] = true; kept.push(f); }
        });
        applyKept();
      });
      list.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-fd-remove]');
        if (!btn) return;
        e.preventDefault();
        kept.splice(Number(btn.dataset.fdRemove), 1);
        applyKept();
        paint();
      });
    }
    input.addEventListener('change', function () { setTimeout(paint); }); // after any page handler that resets the input
    input.addEventListener('dragenter', function () { box.classList.add('drag'); });
    ['dragleave', 'drop'].forEach(function (ev) { input.addEventListener(ev, function () { box.classList.remove('drag'); }); });
    list.addEventListener('click', function (e) {
      var view = e.target.closest('[data-fd-view]');
      if (!view) return;
      e.preventDefault();
      var file = (input.files || [])[Number(view.dataset.fdView)];
      if (file) openPreview(file);
    });
    list.addEventListener('click', function (e) {
      if (!e.target.closest('.fd-clear button')) return;
      e.preventDefault();
      kept = [];
      input.value = '';
      input.dispatchEvent(new Event('change', { bubbles: true }));
    });
    // forms reset by page scripts (e.g. reopening a modal) should drop the old file list too
    if (input.form) input.form.addEventListener('reset', function () { kept = []; setTimeout(paint); });
  }

  window.openFilePreview = openPreview;
  // saved attachments: <a|button data-file-preview data-url="..." data-name="..." data-size="...">
  // (ctrl/cmd-click on a link still opens it in a new tab as usual)
  document.addEventListener('click', function (e) {
    var el = e.target.closest('[data-file-preview]');
    if (!el || e.ctrlKey || e.metaKey || e.shiftKey) return;
    e.preventDefault();
    openPreview({ url: el.dataset.url || el.getAttribute('href'), name: el.dataset.name || el.textContent.trim(), size: el.dataset.size });
  });

  window.enhanceFileInputs = function (root) {
    (root || document).querySelectorAll('input[type=file]:not([data-plain])').forEach(enhanceFileInput);
  };

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { window.enhanceFileInputs(); });
  else window.enhanceFileInputs();
})();
