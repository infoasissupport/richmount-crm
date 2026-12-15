<div class="toasts" id="toasts" aria-live="polite">
    @if(session('toast_success'))
        <div class="toast ok show">
            <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check-circle"/></svg>
            <span>{{ session('toast_success') }}</span>
        </div>
    @endif

    @if(session('toast_error'))
        <div class="toast error show">
            <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-alert"/></svg>
            <span>{{ session('toast_error') }}</span>
        </div>
    @endif

    @if(session('toast_info'))
        <div class="toast info show">
            <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-info"/></svg>
            <span>{{ session('toast_info') }}</span>
        </div>
    @endif

    @if(isset($errors) && $errors->any())
        @foreach($errors->all() as $err)
            <div class="toast error show">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-alert"/></svg>
                <span>{{ $err }}</span>
            </div>
        @endforeach
    @endif
</div>

@if(session('transfer_lock_notice'))
    {{-- the overdue-transfer lock is shown as a centred popup rather than a corner toast --}}
    <div class="modal-wrap confirm-wrap" id="transferLockModal" style="display: grid;" onclick="if(event.target === this) this.remove()">
        <div class="modal confirm-modal" role="alertdialog" aria-modal="true" aria-labelledby="transferLockTitle" aria-describedby="transferLockMessage">
            <span class="confirm-icon tone-danger" aria-hidden="true">
                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><use href="#i-alert"/></svg>
            </span>
            <h3 id="transferLockTitle">Account Actions Locked</h3>
            <p id="transferLockMessage">{{ session('transfer_lock_notice') }}</p>
            <div class="confirm-actions" style="grid-template-columns: 1fr;">
                <button class="btn btn-primary" type="button" onclick="document.getElementById('transferLockModal').remove()">OK, Got It</button>
            </div>
        </div>
    </div>
@endif

<script>
    document.addEventListener('DOMContentLoaded', function () {
        var toasts = document.querySelectorAll('.toasts .toast.show');
        toasts.forEach(function (t) {
            setTimeout(function () {
                t.classList.remove('show');
                setTimeout(function () { t.remove(); }, 300);
            }, 4000);
        });
    });

    window.showToast = function (message, type) {
        type = type || 'ok';
        var container = document.getElementById('toasts');
        if (!container) return;
        var toast = document.createElement('div');
        toast.className = 'toast ' + type + ' show';
        var iconId = type === 'error' ? '#i-alert' : (type === 'info' ? '#i-info' : '#i-check-circle');
        toast.innerHTML = '<svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="' + iconId + '"/></svg><span>' + message + '</span>';
        container.appendChild(toast);
        setTimeout(function () {
            toast.classList.remove('show');
            setTimeout(function () { toast.remove(); }, 300);
        }, 4000);
    };
</script>
