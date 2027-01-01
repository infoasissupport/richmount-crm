/* Dropdowns on phones (768px and below): tapping any <select> opens its options as a sheet at the bottom of the
   screen instead of the browser's own list. The <select> stays the real field: picking an option sets it and fires
   the usual input and change events, so filters, forms and inline onchange handlers work as before.
   Add data-native to a <select> to keep the browser's list. Styles: .sel-sheet in style.css. */
(function () {
  var phone = window.matchMedia('(max-width: 768px)');
  var SEARCH_FROM = 12; // longer lists get a search box
  var TAP_SLOP = 10;    // px a finger may move and still count as a tap

  var sheet = null, current = null, returnFocus = false;
  var touchX = 0, touchY = 0, moved = false;

  function selectFrom(e) {
    if (!phone.matches || e.defaultPrevented || !e.target.closest) return null;
    var select = e.target.closest('select');
    if (!select || select.matches(':disabled, [multiple], [data-native], [aria-disabled="true"]') || select.size > 1) return null;
    return select;
  }

  function titleFor(select) {
    var LABELS = '.field-label, .f-label, .label';
    var label = select.labels && select.labels[0];
    var field = select.closest('.field, .f-field');
    var source = (label && (label.querySelector(LABELS) || (label.contains(select) ? null : label))) || (field && field.querySelector(LABELS));
    var text = (source && source.textContent) || select.getAttribute('aria-label') || select.title || '';
    return text.replace(/\s+/g, ' ').replace(/\s*\*\s*$/, '').trim() || 'Select an option';
  }

  function optionButton(option) {
    var button = document.createElement('button');
    button.type = 'button';
    button.className = 'sel-opt';
    button.setAttribute('role', 'option');
    button.setAttribute('aria-selected', option.selected ? 'true' : 'false');
    button.disabled = option.disabled || option.parentElement.disabled === true;
    button.textContent = option.label || option.text || '\u2014';
    button.addEventListener('click', function () { pick(option); });
    return button;
  }

  function build(select) {
    var title = titleFor(select);
    sheet = document.createElement('div');
    sheet.className = 'sel-sheet';
    sheet.innerHTML = '<div class="sel-panel" role="dialog" aria-modal="true"><div class="sel-head"><b></b><button type="button" class="act" data-sel-close aria-label="Close"><svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg></button></div><div class="sel-list" role="listbox"></div></div>';
    sheet.querySelector('b').textContent = title;
    sheet.querySelector('.sel-panel').setAttribute('aria-label', title);

    var list = sheet.querySelector('.sel-list');
    var group = null;
    Array.prototype.forEach.call(select.options, function (option) {
      var parent = option.parentElement;
      if (option.hidden || option.style.display === 'none' || parent.hidden) return;
      if (parent !== group && parent.tagName === 'OPTGROUP') {
        var head = document.createElement('div');
        head.className = 'sel-group';
        head.textContent = parent.label;
        list.appendChild(head);
      }
      group = parent;
      list.appendChild(optionButton(option));
    });

    if (list.querySelectorAll('.sel-opt').length >= SEARCH_FROM) addSearch(list);

    sheet.addEventListener('click', function (e) {
      if (e.target === sheet || e.target.closest('[data-sel-close]')) close();
    });
    // a tap in the sheet must not count as a click outside the popup or filter panel the field sits in
    ['click', 'mousedown', 'pointerdown', 'input', 'change'].forEach(function (type) {
      sheet.addEventListener(type, function (e) { e.stopPropagation(); });
    });
  }

  function addSearch(list) {
    var search = document.createElement('input');
    search.type = 'search';
    search.className = 'sel-search';
    search.placeholder = 'Search\u2026';
    search.setAttribute('aria-label', 'Search options');
    search.autocomplete = 'off';
    var empty = document.createElement('div');
    empty.className = 'sel-empty';
    empty.textContent = 'No matches';
    empty.hidden = true;
    list.before(search);
    list.appendChild(empty);
    sheet.classList.add('has-search');

    search.addEventListener('input', function () {
      var term = search.value.trim().toLowerCase();
      var found = 0;
      list.querySelectorAll('.sel-opt').forEach(function (button) {
        button.hidden = button.textContent.toLowerCase().indexOf(term) === -1;
        if (!button.hidden) found++;
      });
      list.querySelectorAll('.sel-group').forEach(function (head) { head.hidden = term !== ''; });
      empty.hidden = found > 0;
    });
  }

  function open(select, byTouch) {
    close();
    if (document.activeElement && document.activeElement !== document.body) document.activeElement.blur(); // closes the keyboard
    current = select;
    returnFocus = !byTouch; // focusing a select after a touch can open the phone's own picker
    build(select);
    document.body.appendChild(sheet);
    document.documentElement.classList.add('sel-open');
    fit();

    var chosen = sheet.querySelector('[aria-selected="true"]');
    if (chosen) {
      var list = sheet.querySelector('.sel-list');
      list.scrollTop = chosen.offsetTop - list.offsetTop - (list.clientHeight - chosen.offsetHeight) / 2;
    }
    (chosen || sheet.querySelector('[data-sel-close]')).focus({ preventScroll: true });
  }

  function close() {
    if (!sheet) return;
    sheet.remove();
    document.documentElement.classList.remove('sel-open');
    if (returnFocus && current.isConnected) current.focus({ preventScroll: true });
    sheet = null;
    current = null;
  }

  function pick(option) {
    var select = current;
    var changed = !option.selected;
    close();
    if (!changed || !select.isConnected) return;
    option.selected = true;
    select.dispatchEvent(new Event('input', { bubbles: true }));
    select.dispatchEvent(new Event('change', { bubbles: true }));
  }

  /* keyboard open (search box): keep the sheet inside the part of the screen still visible */
  function fit() {
    var view = window.visualViewport;
    if (!sheet || !view || view.scale > 1.01) return;
    sheet.style.top = view.offsetTop + 'px';
    sheet.style.height = view.height + 'px';
  }
  if (window.visualViewport) {
    window.visualViewport.addEventListener('resize', fit);
    window.visualViewport.addEventListener('scroll', fit);
  }

  document.addEventListener('touchstart', function (e) {
    moved = e.touches.length > 1;
    touchX = e.touches[0].clientX;
    touchY = e.touches[0].clientY;
  }, { passive: true });
  document.addEventListener('touchmove', function (e) {
    if (Math.abs(e.touches[0].clientX - touchX) > TAP_SLOP || Math.abs(e.touches[0].clientY - touchY) > TAP_SLOP) moved = true;
  }, { passive: true });
  document.addEventListener('touchend', function (e) {
    var select = moved || !e.cancelable ? null : selectFrom(e);
    if (!select) return;
    e.preventDefault(); // stops the phone's own picker
    open(select, true);
  }, { passive: false });
  document.addEventListener('mousedown', function (e) {
    var select = e.button === 0 ? selectFrom(e) : null;
    if (!select) return;
    e.preventDefault();
    open(select, false);
  });

  // capture: Escape closes only the sheet, not the popup behind it
  document.addEventListener('keydown', function (e) {
    if (!sheet) return;
    if (e.key === 'Escape') {
      e.preventDefault();
      e.stopPropagation();
      close();
    } else if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault();
      var buttons = Array.prototype.slice.call(sheet.querySelectorAll('.sel-opt:not([hidden]):not(:disabled)'));
      var next = buttons[buttons.indexOf(document.activeElement) + (e.key === 'ArrowDown' ? 1 : -1)];
      if (next) next.focus();
    }
  }, true);
  phone.addEventListener('change', close);
})();
