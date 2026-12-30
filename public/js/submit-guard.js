(function () {
    function addSpinner(btn) {
        if (!btn || btn.querySelector('.btn-spinner')) return;
        const spinner = document.createElement('span');
        spinner.className = 'btn-spinner';
        spinner.setAttribute('aria-hidden', 'true');
        btn.prepend(spinner);
    }

    function removeSpinner(btn) {
        if (!btn) return;
        btn.querySelectorAll('.btn-spinner').forEach(function (el) {
            el.remove();
        });
    }

    window.setButtonLoading = function (btn, loading) {
        if (!btn) return;
        if (loading) {
            btn.classList.add('is-loading');
            btn.setAttribute('aria-busy', 'true');
            addSpinner(btn);
        } else {
            btn.classList.remove('is-loading');
            btn.removeAttribute('aria-busy');
            removeSpinner(btn);
        }
    };

    window.lockFormSubmission = function (form, submitter) {
        if (!(form instanceof HTMLFormElement)) return false;
        if (form.dataset.submitting === '1') return false;

        form.dataset.submitting = '1';

        const buttons = Array.from(form.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]'));
        const activeBtn = (submitter instanceof HTMLElement && buttons.includes(submitter))
            ? submitter
            : (buttons.find(function (b) { return !b.disabled; }) || buttons[0]);

        if (activeBtn) {
            window.setButtonLoading(activeBtn, true);
        }

        // Disable on the next tick so browsers still include the clicked submit button's name/value in POST data.
        setTimeout(function () {
            if (form.dataset.submitting !== '1') return;
            buttons.forEach(function (btn) {
                if (!btn.disabled) {
                    btn.dataset.submitLocked = '1';
                    btn.disabled = true;
                }
            });
            if (activeBtn && !activeBtn.disabled) {
                activeBtn.dataset.submitLocked = '1';
                activeBtn.disabled = true;
            }
        }, 0);

        return true;
    };

    window.resetFormSubmissionState = function (root) {
        const scope = root instanceof HTMLElement ? root : document;
        const forms = scope instanceof HTMLFormElement
            ? [scope]
            : Array.from(scope.querySelectorAll('form[data-submitting]'));

        forms.forEach(function (form) {
            delete form.dataset.submitting;
        });

        scope.querySelectorAll('[data-submit-locked]').forEach(function (btn) {
            btn.disabled = false;
            delete btn.dataset.submitLocked;
        });

        scope.querySelectorAll('.is-loading').forEach(function (btn) {
            window.setButtonLoading(btn, false);
        });
    };

    document.addEventListener('submit', function (event) {
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) return;
        if (event.defaultPrevented) return;
        if (form.dataset.noLoading === '1') return;

        const method = (form.getAttribute('method') || 'get').trim().toUpperCase();
        if (method === 'GET' || form.getAttribute('target') === '_blank') return;

        if (form.dataset.submitting === '1') {
            event.preventDefault();
            event.stopPropagation();
            return;
        }

        window.lockFormSubmission(form, event.submitter || document.activeElement);
    });

    window.addEventListener('pageshow', function () {
        window.resetFormSubmissionState(document);
    });
})();
