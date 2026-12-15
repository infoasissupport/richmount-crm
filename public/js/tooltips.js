/* Rich Mount ERP — styled hover tooltips for icon action buttons (.act, and anything with data-tip).
   The button's title moves into data-tip on first hover (so the browser's own tooltip doesn't show as well),
   and one fixed-position bubble is placed above it, so table scroll areas can't clip it.
   Text cut off with … anywhere shows its full text on hover, automatically; data-tip-overflow="…" sets
   what that bubble says (e.g. vendor plus description), and it too shows only while the text is truncated.
   Styles live in style.css (.ui-tip). */
(function () {
  'use strict';

  var SELECTOR = '[data-tip], [data-tip-overflow], .act[title]';
  var bubble = null;
  var current = null;

  function ensureBubble() {
    if (!bubble) {
      bubble = document.createElement('div');
      bubble.className = 'ui-tip';
      bubble.setAttribute('role', 'tooltip');
      document.body.appendChild(bubble);
    }

    return bubble;
  }

  function isTruncated(el) {
    return el.scrollWidth > el.clientWidth + 1 || el.scrollHeight > el.clientHeight + 1;
  }

  function show(el) {
    if (el.hasAttribute('data-tip-overflow')) {
      var full = el.getAttribute('data-tip-overflow') || el.textContent.replace(/\s+/g, ' ').trim();
      if (!full || !isTruncated(el)) {
        hide();
        current = el;
        return;
      }
      el.removeAttribute('title');
      place(el, full, true);
      return;
    }
    if (el.hasAttribute('title')) {
      if (!el.dataset.tip) {
        el.dataset.tip = el.getAttribute('title');
      }
      if (!el.hasAttribute('aria-label')) {
        el.setAttribute('aria-label', el.dataset.tip);
      }
      el.removeAttribute('title');
    }
    if (!el.dataset.tip) {
      return;
    }

    place(el, el.dataset.tip, false);
  }

  function place(el, text, wrap) {
    var tip = ensureBubble();
    current = el;
    tip.textContent = text;
    tip.classList.toggle('wrap', wrap);
    tip.classList.remove('below');
    tip.classList.add('show');

    var r = el.getBoundingClientRect();
    var w = tip.offsetWidth;
    var h = tip.offsetHeight;
    var left = Math.min(Math.max(8, r.left + r.width / 2 - w / 2), window.innerWidth - w - 8);
    var top = r.top - h - 8;
    if (top < 8) {
      top = r.bottom + 8;
      tip.classList.add('below');
    }
    tip.style.left = left + 'px';
    tip.style.top = top + 'px';
    tip.style.setProperty('--tip-x', (r.left + r.width / 2 - left) + 'px');
  }

  function hide() {
    current = null;
    if (bubble) {
      bubble.classList.remove('show');
    }
  }

  // any text the page cuts off with … (text-overflow: ellipsis or a line clamp) gets its full text on hover,
  // without markup: the nearest such element (up to a few levels above the pointer) that is actually truncated
  var SKIP = /^(INPUT|TEXTAREA|SELECT|OPTION|BUTTON|SVG|USE|PATH|IMG|BODY|HTML)$/i;
  function findClipped(node) {
    for (var depth = 0; node && node.nodeType === 1 && depth < 5; depth++, node = node.parentElement) {
      if (SKIP.test(node.tagName) || node.isContentEditable) {
        if (/^(BODY|HTML)$/i.test(node.tagName)) {
          return null;
        }
        continue;
      }
      var cs = window.getComputedStyle(node);
      var clips = cs.textOverflow === 'ellipsis' || (cs.webkitLineClamp && cs.webkitLineClamp !== 'none');
      if (clips && isTruncated(node) && node.textContent.trim()) {
        return node;
      }
    }

    return null;
  }
  function showClipped(el) {
    var full = el.getAttribute('title') || el.textContent.replace(/\s+/g, ' ').trim();
    if (el.hasAttribute('title')) {
      el.dataset.tipOverflow = full;
      el.removeAttribute('title');
    }
    place(el, el.getAttribute('data-tip-overflow') || full, true);
  }

  document.addEventListener('mouseover', function (e) {
    var el = e.target.closest ? e.target.closest(SELECTOR) : null;
    if (!el && e.target.nodeType === 1) {
      var clipped = findClipped(e.target);
      if (clipped) {
        if (clipped !== current) {
          showClipped(clipped);
        }
        return;
      }
    }
    if (el && el !== current) {
      show(el);
    } else if (!el && current) {
      hide();
    }
  });
  document.addEventListener('focusin', function (e) {
    var el = e.target.closest ? e.target.closest(SELECTOR) : null;
    if (el) {
      show(el);
    }
  });
  document.addEventListener('focusout', hide);
  document.addEventListener('click', hide, true);
  window.addEventListener('scroll', hide, true);
  window.addEventListener('resize', hide);
})();
