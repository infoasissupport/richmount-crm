<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Rich Mount Business Suite') · Rich Mount Business Suite</title>
    <link rel="icon" href="{{ asset('images/rich-mount-mark.png') }}" type="image/png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/style.css') }}?v={{ @filemtime(public_path('css/style.css')) }}">
    @stack('styles')
</head>
<body data-page="@yield('page_id', 'dashboard')">
<div class="app" id="app">
    {{-- Reusable Sidebar --}}
    @include('partials.sidebar')

    <div class="scrim" id="scrim" onclick="document.getElementById('app').classList.remove('nav-open')"></div>

    <div class="main">
        {{-- Reusable Topbar --}}
        @include('partials.topbar')

        <main class="content" id="content">
            @yield('content')
            @include('partials.footer')
        </main>
    </div>
</div>

{{-- Global Toast Notifications --}}
@include('partials.toasts')
@include('partials.confirm-modal')

{{-- Standard Icon Sprite & Global Scripts --}}
<script src="{{ asset('js/icons.js') }}?v={{ @filemtime(public_path('js/icons.js')) }}"></script>
<script src="{{ asset('js/sidebar.js') }}?v={{ @filemtime(public_path('js/sidebar.js')) }}"></script>
<script src="{{ asset('js/file-drop.js') }}?v={{ @filemtime(public_path('js/file-drop.js')) }}"></script>
<script src="{{ asset('js/tooltips.js') }}?v={{ @filemtime(public_path('js/tooltips.js')) }}"></script>
<script src="{{ asset('js/file-preview.js') }}?v={{ @filemtime(public_path('js/file-preview.js')) }}"></script>
<script src="{{ asset('js/attachment-window.js') }}?v={{ @filemtime(public_path('js/attachment-window.js')) }}"></script>
<script src="{{ asset('js/submit-guard.js') }}?v={{ @filemtime(public_path('js/submit-guard.js')) }}"></script>
<script src="{{ asset('js/modal-viewport.js') }}?v={{ @filemtime(public_path('js/modal-viewport.js')) }}"></script>
<script src="{{ asset('js/select-sheet.js') }}?v={{ @filemtime(public_path('js/select-sheet.js')) }}"></script>
<script>
    // Setup AJAX CSRF
    window.csrfToken = '{{ csrf_token() }}';

    // Live search: inputs marked data-live-search submit their form 500ms after typing stops (and at once when
    // cleared with ✕ or Enter). After the reload, focus and the caret go back into the box that was being typed in.
    (function () {
        document.querySelectorAll('input[data-live-search]').forEach(function (input) {
            var timer = null;
            var lastValue = input.value.trim();
            var submit = function () {
                clearTimeout(timer);
                if (input.value.trim() === lastValue) return;
                lastValue = input.value.trim();
                sessionStorage.setItem('rm_live_search_focus', input.name);
                input.form.requestSubmit ? input.form.requestSubmit() : input.form.submit();
            };

            input.addEventListener('input', function () {
                clearTimeout(timer);
                timer = setTimeout(submit, input.value === '' ? 0 : 500);
            });
            input.addEventListener('search', submit);
            input.addEventListener('keydown', function (e) {
                if (e.key === 'Enter') { e.preventDefault(); lastValue = null; submit(); }
            });

            if (sessionStorage.getItem('rm_live_search_focus') === input.name) {
                sessionStorage.removeItem('rm_live_search_focus');
                input.focus();
                var end = input.value.length;
                input.setSelectionRange(end, end);
            }
        });
    })();
    
    // Sidebar toggle: slide-in drawer below 1200px, collapse to icons on desktop
    (function () {
        const app = document.getElementById('app');
        if (!app) return;

        if (localStorage.getItem('rm_sidebar_collapsed') === 'true') {
            app.classList.add('collapsed');
        }

        document.getElementById('menuToggle')?.addEventListener('click', function () {
            if (window.innerWidth < 1200) {
                app.classList.toggle('nav-open');
            } else {
                const collapsed = app.classList.toggle('collapsed');
                localStorage.setItem('rm_sidebar_collapsed', collapsed);
                const pref = document.getElementById('prefCollapse');
                if (pref) pref.checked = collapsed;
            }
        });
    })();

    // Header search: asks the server for matching records and lists them under the box.
    (function () {
        const input = document.getElementById('globalSearch');
        const box = document.getElementById('gsResults');
        if (!input || !box) return;

        const searchUrl = @json(route('search', [], false));
        const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const sameOriginUrl = raw => {
            try {
                const u = new URL(raw, window.location.origin);
                return u.pathname + u.search + u.hash;
            } catch {
                return raw;
            }
        };
        const icon = name => '<svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-' + name + '"/></svg>';
        let timer = null, controller = null, focusIndex = -1;

        const items = () => Array.from(box.querySelectorAll('.gs-item'));
        const close = () => { box.hidden = true; focusIndex = -1; document.getElementById('topbar')?.classList.remove('search-open'); };
        const setFocus = i => {
            const list = items();
            if (!list.length) return;
            focusIndex = (i + list.length) % list.length;
            list.forEach((el, n) => el.classList.toggle('focus', n === focusIndex));
            list[focusIndex].scrollIntoView({ block: 'nearest' });
        };

        function render(term, groups) {
            focusIndex = -1;
            box.innerHTML = groups.length
                ? groups.map(g => '<div class="gs-group">' + esc(g.label) + '</div>' + g.items.map(it =>
                    '<a class="gs-item" href="' + esc(sameOriginUrl(it.url)) + '"><span class="gs-ic">' + icon(g.icon) + '</span><span><strong>' + esc(it.title) + '</strong><small>' + esc(it.subtitle) + '</small></span></a>'
                  ).join('')).join('')
                : '<div class="gs-empty">No results for “' + esc(term) + '”</div>';
            box.hidden = false;
        }

        function search() {
            const term = input.value.trim();
            if (term.length < 2) { close(); return; }
            controller?.abort();
            controller = new AbortController();
            box.innerHTML = '<div class="gs-empty">Searching…</div>';
            box.hidden = false;
            fetch(searchUrl + '?q=' + encodeURIComponent(term), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                signal: controller.signal
            })
                .then(r => r.ok ? r.json() : Promise.reject(r))
                .then(data => { if (input.value.trim() === term) render(term, data.groups || []); })
                .catch(err => { if (err.name !== 'AbortError') box.innerHTML = '<div class="gs-empty">Search failed. Please try again.</div>'; });
        }

        input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(search, 250); });
        input.addEventListener('focus', () => { if (input.value.trim().length >= 2 && box.innerHTML) box.hidden = false; });
        input.addEventListener('keydown', e => {
            if (e.key === 'ArrowDown') { e.preventDefault(); setFocus(focusIndex + 1); }
            else if (e.key === 'ArrowUp') { e.preventDefault(); setFocus(focusIndex - 1); }
            else if (e.key === 'Enter') {
                e.preventDefault();
                const target = items()[focusIndex >= 0 ? focusIndex : 0];
                if (target) {
                    window.location.href = target.getAttribute('href') || target.href;
                } else {
                    clearTimeout(timer);
                    search();
                }
            }
            else if (e.key === 'Escape') { close(); input.blur(); }
        });
        document.addEventListener('click', e => { if (!e.target.closest('#gsearch')) box.hidden = true; });

        document.getElementById('searchToggle')?.addEventListener('click', () => {
            const topbar = document.getElementById('topbar');
            if (topbar?.classList.toggle('search-open')) input.focus();
        });
    })();
</script>
@include('partials.local-datetime')
<script>
    // Global keyboard shortcut Ctrl + K / Cmd + K
    document.addEventListener('keydown', function(e) {
        if ((e.ctrlKey || e.metaKey) && e.key === 'k') {
            e.preventDefault();
            document.getElementById('globalSearch')?.focus();
        }
    });
</script>
<script>
    // --page-head-h: live height of the page title bar, so section headers can stick just below it (see .bill-head in style.css)
    (function () {
        const head = document.getElementById('pageHead');
        if (!head || !window.ResizeObserver) return;
        const setHeight = () => document.documentElement.style.setProperty('--page-head-h', head.offsetHeight + 'px');
        new ResizeObserver(setHeight).observe(head);
        setHeight();
    })();
</script>
@stack('scripts')
</body>
</html>
