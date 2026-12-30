/* Rich Mount ERP — attachments, receipts and bills open in their own browser window.
   <a href="…" target="_blank" rel="noopener" data-attachment-window>
   Ctrl/Cmd/Shift click, or a blocked popup, keeps the link's normal new tab. */
(function () {
  'use strict';

  document.addEventListener('click', function (e) {
    var link = e.target.closest ? e.target.closest('a[data-attachment-window]') : null;
    if (!link || e.defaultPrevented || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) {
      return;
    }
    var width = Math.min(1100, screen.availWidth);
    var height = Math.min(800, screen.availHeight);
    var left = Math.round((screen.availWidth - width) / 2);
    var top = Math.round((screen.availHeight - height) / 2);
    var win = window.open('', '_blank', 'popup,width=' + width + ',height=' + height + ',left=' + left + ',top=' + top);
    if (!win) {
      return;
    }
    e.preventDefault();
    win.opener = null;
    win.location.href = link.href;
  });
})();
