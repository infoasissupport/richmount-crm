{{-- Live DOM sync for transfer status, cash balances, KPIs, and open details modal on Expenses & Finance --}}
@push('scripts')
<script>
    (function () {
        const hostId = @json($transferHostId ?? 'transfersTable');
        let currentSig = document.getElementById(hostId)?.dataset.transferSig || '';
        let syncInFlight = false;
        let pendingSync = false;

        const isVisibleModal = id => {
            const el = document.getElementById(id);
            return Boolean(el && el.style.display !== 'none' && el.style.display !== '');
        };

        const isEditingBusy = () => {
            const blockingModals = [
                'transferModal', 'expenseModal', 'ledgerModal', 'editTransferModal',
                'trEditModal', 'trApproveModal', 'trRejectModal', 'trVerifyModal', 'trAdjustModal', 'trResubmitModal',
            ];
            if (blockingModals.some(isVisibleModal)) return true;

            const active = document.activeElement;
            if (active && active.matches('input, select, textarea') && active.closest('#' + hostId + ', #cashTable, #expenseHistory, #expenseBills')) {
                return true;
            }
            return false;
        };

        function swapElement(doc, selector) {
            const nextEl = doc.querySelector(selector);
            const curEl = document.querySelector(selector);
            if (nextEl && curEl) {
                curEl.replaceWith(nextEl);
                return true;
            }
            return false;
        }

        function syncLockBanner(doc) {
            const nextBanner = doc.getElementById('transferLockBanner');
            const curBanner = document.getElementById('transferLockBanner');
            if (nextBanner && curBanner) {
                curBanner.replaceWith(nextBanner);
            } else if (nextBanner && !curBanner) {
                const kpis = document.getElementById('kpis');
                kpis?.parentNode?.insertBefore(nextBanner, kpis);
            } else if (!nextBanner && curBanner) {
                curBanner.remove();
            }
        }

        function applyLiveHtml(html, nextSig) {
            const doc = new DOMParser().parseFromString(html, 'text/html');
            if (!doc.getElementById(hostId)) return;

            syncLockBanner(doc);
            swapElement(doc, '#pageHead .page-actions');
            swapElement(doc, '#kpis');
            swapElement(doc, '#' + hostId);
            swapElement(doc, '#cashTable');
            swapElement(doc, '#expenseBills');

            currentSig = document.getElementById(hostId)?.dataset.transferSig || nextSig || currentSig;

            if (typeof window.hydrateLocalDateTimes === 'function') {
                window.hydrateLocalDateTimes(document);
            }
            if (typeof window.syncOpenTransferDetails === 'function') {
                window.syncOpenTransferDetails(document);
            }
        }

        function refreshTransfersLive(nextSig) {
            if (syncInFlight) {
                pendingSync = true;
                return;
            }
            if (isEditingBusy()) {
                pendingSync = true;
                return;
            }

            syncInFlight = true;
            pendingSync = false;

            fetch(window.location.href, {
                headers: { 'Accept': 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin'
            })
            .then(function (r) { return r.ok ? r.text() : null; })
            .then(function (html) {
                if (html && !isEditingBusy()) {
                    applyLiveHtml(html, nextSig);
                }
            })
            .catch(function () {})
            .finally(function () {
                syncInFlight = false;
                if (pendingSync && !isEditingBusy()) {
                    refreshTransfersLive(nextSig);
                }
            });
        }

        window.addEventListener('rm:live-sync', function (e) {
            const nextSig = e.detail && e.detail.transfer_sig;
            if (!nextSig || nextSig === currentSig) return;
            refreshTransfersLive(nextSig);
        });

        window.addEventListener('rm:transfer-modal-closed', function () {
            if (pendingSync) {
                refreshTransfersLive(currentSig);
            }
        });
    })();
</script>
@endpush
