/* Rich Mount ERP — preview popup for attachment links.
   <a href="…" data-preview="image|pdf" data-preview-title="name.png" [data-preview-download="file.pdf"]> opens the file in a popup instead of a new tab;
   Ctrl/Cmd/Shift/middle click still opens the tab. Close with ✕, Esc or a click on the dark backdrop.
   Images can be zoomed (50%–400%) with the − / + buttons, the + / - / 0 keys or Ctrl + mouse wheel; click the % to reset.
   Styles live in style.css (.fp-*). */
(function () {
  'use strict';

  var wrap = null;
  var zoom = 1;
  var ZOOM_MIN = 0.5;
  var ZOOM_MAX = 4;
  var ZOOM_STEP = 0.25;

  function icon(name) {
    return '<svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-' + name + '"/></svg>';
  }

  function build() {
    wrap = document.createElement('div');
    wrap.className = 'fp-wrap';
    wrap.hidden = true;
    wrap.innerHTML =
      '<div class="fp-box" role="dialog" aria-modal="true" aria-labelledby="fpTitle">' +
        '<div class="fp-head">' +
          '<strong id="fpTitle" class="fp-title"></strong>' +
          '<span class="fp-zoom">' +
            '<button type="button" class="icon-btn fp-zoom-out" data-tip="Zoom out" aria-label="Zoom out">' + icon('zoom-out') + '</button>' +
            '<button type="button" class="fp-zoom-level" data-tip="Reset zoom" aria-label="Reset zoom">100%</button>' +
            '<button type="button" class="icon-btn fp-zoom-in" data-tip="Zoom in" aria-label="Zoom in">' + icon('zoom-in') + '</button>' +
          '</span>' +
          '<a class="icon-btn fp-open" target="_blank" rel="noopener" data-tip="Open in new tab" aria-label="Open in new tab">' + icon('share') + '</a>' +
          '<a class="icon-btn fp-download" download data-tip="Download" aria-label="Download">' + icon('download') + '</a>' +
          '<button type="button" class="icon-btn fp-close" data-tip="Close" aria-label="Close">' + icon('x') + '</button>' +
        '</div>' +
        '<div class="fp-body"></div>' +
      '</div>';
    document.body.appendChild(wrap);

    wrap.addEventListener('click', function (e) {
      if (e.target === wrap || e.target.closest('.fp-close')) {
        close();
      } else if (e.target.closest('.fp-zoom-in')) {
        setZoom(zoom + ZOOM_STEP);
      } else if (e.target.closest('.fp-zoom-out')) {
        setZoom(zoom - ZOOM_STEP);
      } else if (e.target.closest('.fp-zoom-level')) {
        setZoom(1);
      }
    });

    // Ctrl + mouse wheel (or trackpad pinch) zooms the picture instead of the page
    wrap.querySelector('.fp-body').addEventListener('wheel', function (e) {
      if (!e.ctrlKey || wrap.classList.contains('is-pdf')) {
        return;
      }
      e.preventDefault();
      setZoom(zoom + (e.deltaY < 0 ? ZOOM_STEP : -ZOOM_STEP));
    }, { passive: false });
  }

  /** Sets the image zoom (clamped), keeping the point at the centre of the view in place. */
  function setZoom(value) {
    var img = wrap && wrap.querySelector('.fp-body img');
    if (!img) {
      return;
    }
    var body = wrap.querySelector('.fp-body');
    var next = Math.min(ZOOM_MAX, Math.max(ZOOM_MIN, Math.round(value * 100) / 100));
    var centreX = (body.scrollLeft + body.clientWidth / 2) / body.scrollWidth;
    var centreY = (body.scrollTop + body.clientHeight / 2) / body.scrollHeight;

    zoom = next;
    img.style.width = (zoom * 100) + '%';
    wrap.querySelector('.fp-zoom-level').textContent = Math.round(zoom * 100) + '%';
    wrap.querySelector('.fp-zoom-out').disabled = zoom <= ZOOM_MIN;
    wrap.querySelector('.fp-zoom-in').disabled = zoom >= ZOOM_MAX;

    body.scrollLeft = centreX * body.scrollWidth - body.clientWidth / 2;
    body.scrollTop = centreY * body.scrollHeight - body.clientHeight / 2;
  }

  function open(link) {
    if (!wrap) {
      build();
    }

    var url = link.href;
    var type = link.dataset.preview;
    var title = link.dataset.previewTitle || link.textContent.trim();
    var body = wrap.querySelector('.fp-body');

    wrap.querySelector('.fp-title').textContent = title;
    wrap.querySelector('.fp-open').href = url;
    // data-preview-download-url: a separate address that sends the file as a download (e.g. a PDF viewed inline in the popup)
    wrap.querySelector('.fp-download').href = link.dataset.previewDownloadUrl || url;
    // save under data-preview-download, else the title when it is a file name (has an extension), else the file's own name
    var fileName = link.dataset.previewDownload
      || (/\.[a-z0-9]{2,5}$/i.test(title) ? title : decodeURIComponent(url.split('?')[0].split('/').pop()));
    wrap.querySelector('.fp-download').setAttribute('download', fileName);
    wrap.classList.toggle('is-pdf', type === 'pdf');

    body.innerHTML = '';
    if (type === 'pdf') {
      var frame = document.createElement('iframe');
      frame.src = url;
      frame.title = title;
      body.appendChild(frame);
    } else {
      var img = document.createElement('img');
      img.src = url;
      img.alt = title;
      body.appendChild(img);
    }
    zoom = 1;
    setZoom(1);

    wrap.hidden = false;
    document.body.classList.add('fp-lock');
    wrap.querySelector('.fp-close').focus();
  }

  function close() {
    if (!wrap || wrap.hidden) {
      return;
    }
    wrap.hidden = true;
    wrap.querySelector('.fp-body').innerHTML = '';
    document.body.classList.remove('fp-lock');
  }

  document.addEventListener('click', function (e) {
    var link = e.target.closest ? e.target.closest('a[data-preview]') : null;
    if (!link || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) {
      return;
    }
    e.preventDefault();
    open(link);
  });

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      close();
      return;
    }
    if (!wrap || wrap.hidden || wrap.classList.contains('is-pdf') || e.ctrlKey || e.metaKey || e.altKey) {
      return;
    }
    if (e.key === '+' || e.key === '=') {
      setZoom(zoom + ZOOM_STEP);
    } else if (e.key === '-' || e.key === '_') {
      setZoom(zoom - ZOOM_STEP);
    } else if (e.key === '0') {
      setZoom(1);
    }
  });
})();
