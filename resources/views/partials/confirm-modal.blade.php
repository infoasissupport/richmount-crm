{{--
    App-styled confirm popup, used instead of the browser's confirm() box.
    Put data-confirm="Message" on a <form>; optional data-confirm-title, data-confirm-ok (button text),
    data-confirm-tone (primary | success | danger) and data-confirm-icon (an icon name from icons.js).
--}}
<div class="modal-wrap confirm-wrap" id="confirmModal" style="display: none;" onclick="if(event.target === this) closeConfirmModal()">
    <div class="modal confirm-modal" role="alertdialog" aria-modal="true" aria-labelledby="confirmModalTitle" aria-describedby="confirmModalMessage">
        <span class="confirm-icon" id="confirmModalIcon" aria-hidden="true">
            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><use href="#i-alert"/></svg>
        </span>
        <h3 id="confirmModalTitle">Are you sure?</h3>
        <p id="confirmModalMessage"></p>
        <div class="confirm-actions">
            <button class="btn btn-ghost" type="button" onclick="closeConfirmModal()">Cancel</button>
            <button class="btn btn-primary" type="button" id="confirmModalOk">Confirm</button>
        </div>
    </div>
</div>

<script>
    (function () {
        const modal = document.getElementById('confirmModal');
        const okButton = document.getElementById('confirmModalOk');
        const iconWrap = document.getElementById('confirmModalIcon');
        const tones = { primary: 'btn-primary', success: 'btn-success', danger: 'btn-danger' };
        let pendingForm = null;

        window.closeConfirmModal = function () {
            modal.style.display = 'none';
            pendingForm = null;
        };

        // Forms with data-confirm ask first; OK submits the form for real.
        document.addEventListener('submit', function (event) {
            const form = event.target;
            if (!(form instanceof HTMLFormElement) || !form.dataset.confirm) return;
            event.preventDefault();

            const tone = tones[form.dataset.confirmTone] ? form.dataset.confirmTone : 'primary';
            pendingForm = form;
            document.getElementById('confirmModalTitle').textContent = form.dataset.confirmTitle || 'Are you sure?';
            document.getElementById('confirmModalMessage').textContent = form.dataset.confirm;
            okButton.textContent = form.dataset.confirmOk || 'Confirm';
            okButton.className = 'btn ' + tones[tone];
            iconWrap.className = 'confirm-icon tone-' + tone;
            iconWrap.querySelector('use').setAttribute('href', '#i-' + (form.dataset.confirmIcon || (tone === 'danger' ? 'alert' : 'check-circle')));

            modal.style.display = 'flex';
            okButton.focus();
        }, true);

        okButton.addEventListener('click', function () {
            const form = pendingForm;
            if (!form || okButton.disabled) return;
            okButton.disabled = true;
            window.setButtonLoading && window.setButtonLoading(okButton, true);
            form.dataset.submitting = '1';
            form.submit();
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && modal.style.display !== 'none') closeConfirmModal();
        });

        // a page restored from the back/forward cache must not keep the OK button disabled
        window.addEventListener('pageshow', function () {
            okButton.disabled = false;
            window.setButtonLoading && window.setButtonLoading(okButton, false);
            closeConfirmModal();
        });
    })();
</script>
