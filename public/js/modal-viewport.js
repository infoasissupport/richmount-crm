/* Popups on iPhone / iPad (all iOS browsers). Does nothing anywhere else.
   iOS keeps the page at full height when the keyboard opens and slides it instead, so a popup pinned to the page
   ends up partly behind the keyboard with the page showing below it. While any popup is open this file:
   - locks the page behind it (html.modal-lock), leaving only the popup's own scroll areas scrollable
   - while the keyboard is open, fits the popup to the part of the screen still visible
     (html.modal-kb + --vv-top / --vv-height, used by the "Popups on iPhone" rules in style.css) */
(function () {
  if (!(window.CSS && CSS.supports && CSS.supports('-webkit-touch-callout', 'none'))) return;

  var POPUPS = '.modal-wrap, .drawer-wrap, .fp-wrap, .sel-sheet';
  var EDITABLE = 'input:not([type=checkbox]):not([type=radio]):not([type=file]):not([type=button]):not([type=submit]), textarea, select, [contenteditable=true]';
  var SHORT_HEIGHT = 260; // landscape with keyboard: too low for a fixed header and footer

  var root = document.documentElement;
  var viewport = window.visualViewport;
  var locked = false;
  var savedX = 0, savedY = 0;
  var startX = 0, startY = 0;
  var checkQueued = false, fitQueued = false;

  function isOpen(popup) {
    return getComputedStyle(popup).display !== 'none';
  }

  function focusedField() {
    var el = document.activeElement;
    return el && el.matches && el.matches(EDITABLE) && el.closest(POPUPS) ? el : null;
  }

  function scrolls(el, axis) {
    var style = getComputedStyle(el);
    var overflow = axis === 'y' ? style.overflowY : style.overflowX;
    if (overflow !== 'auto' && overflow !== 'scroll') return false;
    return axis === 'y' ? el.scrollHeight > el.clientHeight : el.scrollWidth > el.clientWidth;
  }

  /* ---------- page lock ---------- */
  function check() {
    checkQueued = false;
    var open = Array.prototype.some.call(document.querySelectorAll(POPUPS), isOpen);
    if (open === locked) return;
    locked = open;
    if (open) {
      savedX = window.scrollX;
      savedY = window.scrollY;
      root.classList.add('modal-lock');
      fit();
    } else {
      root.classList.remove('modal-lock');
      clearFit();
      restoreScroll();
    }
  }

  function queueCheck() {
    if (checkQueued) return;
    checkQueued = true;
    requestAnimationFrame(check);
  }

  /* iOS may move the page to reveal a field: put it back where the user left it */
  function restoreScroll() {
    if (window.scrollX !== savedX || window.scrollY !== savedY) window.scrollTo(savedX, savedY);
  }

  /* ---------- keyboard ---------- */
  function clearFit() {
    root.classList.remove('modal-kb', 'modal-kb-short');
    root.style.removeProperty('--vv-top');
    root.style.removeProperty('--vv-height');
  }

  function fit() {
    fitQueued = false;
    if (!locked || !viewport) return;

    var zoomed = viewport.scale > 1.01;
    var height = Math.round(viewport.height * viewport.scale); // the visible height without pinch zoom
    var covered = root.clientHeight - height;
    // a keyboard covers far more than the browser's own bars; a hardware keyboard only shows its thin bar
    var keyboardOpen = covered > 150 || (covered > 30 && focusedField() !== null);

    if (!keyboardOpen) {
      if (root.classList.contains('modal-kb')) {
        clearFit();
        restoreScroll();
      }
      return;
    }

    root.style.setProperty('--vv-top', (zoomed ? 0 : Math.max(0, Math.round(viewport.offsetTop))) + 'px');
    if (root.style.getPropertyValue('--vv-height') !== height + 'px') {
      root.style.setProperty('--vv-height', height + 'px');
      root.classList.add('modal-kb');
      root.classList.toggle('modal-kb-short', height < SHORT_HEIGHT);
      revealField();
    }
  }

  function queueFit() {
    if (fitQueued) return;
    fitQueued = true;
    requestAnimationFrame(fit);
  }

  /* scrolls the popup's own body (never the page) until the focused field is in view */
  function revealField() {
    var field = focusedField();
    if (!field) return;
    var box = field.parentElement;
    while (box && !box.matches(POPUPS) && !scrolls(box, 'y')) box = box.parentElement;
    if (!box || box.matches(POPUPS)) return;

    var gap = 12;
    var fieldRect = field.getBoundingClientRect();
    var boxRect = box.getBoundingClientRect();
    if (fieldRect.top < boxRect.top + gap || fieldRect.height > boxRect.height - 2 * gap) {
      box.scrollTop -= boxRect.top + gap - fieldRect.top;
    } else if (fieldRect.bottom > boxRect.bottom - gap) {
      box.scrollTop += fieldRect.bottom - boxRect.bottom + gap;
    }
  }

  /* ---------- touch: only areas inside the popup that can still scroll may move ---------- */
  function canMove(target, dx, dy) {
    var vertical = Math.abs(dy) >= Math.abs(dx);
    var popup = target.closest(POPUPS);
    if (!popup) return false;
    if (target.matches('input[type=range]') || (!vertical && target.matches('input'))) return true;

    for (var el = target; el && el !== popup; el = el.parentElement) {
      if (!scrolls(el, vertical ? 'y' : 'x')) continue;
      var move = vertical ? dy : dx;
      var position = vertical ? el.scrollTop : el.scrollLeft;
      var end = vertical ? el.scrollHeight - el.clientHeight : el.scrollWidth - el.clientWidth;
      if (move > 0 ? position > 0 : position < end - 1) return true;
    }
    return false;
  }

  document.addEventListener('touchstart', function (e) {
    startX = e.touches[0].clientX;
    startY = e.touches[0].clientY;
  }, { passive: true });

  document.addEventListener('touchmove', function (e) {
    if (!locked || !e.cancelable) return;
    // pinch zoom, and moving around a zoomed-in page, stay available
    if (e.touches.length > 1 || (viewport && viewport.scale > 1.01)) return;
    var target = e.target.nodeType === 1 ? e.target : e.target.parentElement;
    if (!target) return;
    // dragging a text selection
    var active = document.activeElement;
    if (active === target && typeof active.selectionStart === 'number' && active.selectionStart !== active.selectionEnd) return;
    if (!canMove(target, e.touches[0].clientX - startX, e.touches[0].clientY - startY)) e.preventDefault();
  }, { passive: false });

  if (viewport) {
    viewport.addEventListener('resize', queueFit);
    viewport.addEventListener('scroll', queueFit);
  }
  document.addEventListener('focusin', function () {
    if (!locked) return;
    queueFit();
    if (root.classList.contains('modal-kb')) requestAnimationFrame(revealField);
  });
  document.addEventListener('focusout', queueFit);

  // popups are opened in several ways (class, inline display, hidden, added to the page): watch for all of them
  new MutationObserver(function (changes) {
    var relevant = changes.some(function (change) {
      return change.type === 'childList' || change.target.matches(POPUPS);
    });
    if (relevant) queueCheck();
  }).observe(document.body, { subtree: true, childList: true, attributes: true, attributeFilter: ['class', 'style', 'hidden'] });

  check();
})();
