/* Rich Mount ERP — styled hover tooltips for icon action buttons (.act, and anything with data-tip).
   The button's title moves into data-tip on first hover (so the browser's own tooltip doesn't show as well),
   and one fixed-position bubble is placed above it, so table scroll areas can't clip it.
   Styles live in style.css (.ui-tip). */
(function () {
  'use strict';

  var SELECTOR = '[data-tip], .act[title]';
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

  function show(el) {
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

    var tip = ensureBubble();
    current = el;
    tip.textContent = el.dataset.tip;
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

  document.addEventListener('mouseover', function (e) {
    var el = e.target.closest ? e.target.closest(SELECTOR) : null;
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
