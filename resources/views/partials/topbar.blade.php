@php
    $authUser = auth()->user();
    $unreadNotifCount = $authUser ? $authUser->unreadNotifications()->count() : 0;
    $recentNotifications = $authUser ? $authUser->notifications()->take(20)->get() : collect();
    $activeBranchSession = session('active_branch_id');
    $allBranches = \App\Models\Branch::active()->get();

    if ($activeBranchSession === 'all' || ($authUser && ($authUser->all_branches || $authUser->isSuperAdmin()) && !$activeBranchSession)) {
        $activeBranchId = 'all';
        $branchLabel = 'All Branches';
    } elseif ($activeBranchSession && $activeBranch = $allBranches->firstWhere('id', (int)$activeBranchSession)) {
        $activeBranchId = $activeBranch->id;
        $branchLabel = $activeBranch->short_name ?: $activeBranch->name;
    } elseif ($authUser && $authUser->branch) {
        $activeBranchId = $authUser->branch->id;
        $branchLabel = $authUser->branch->short_name ?: $authUser->branch->name;
    } else {
        $activeBranchId = 'all';
        $branchLabel = 'All Branches';
    }
@endphp

<header class="topbar" id="topbar">
    <button class="tb-btn" id="menuToggle" aria-label="Toggle menu" data-tip="Toggle menu">
        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-menu"/></svg>
    </button>

    <a class="tb-logo" href="{{ route('dashboard') }}" aria-label="Rich Mount Business Suite - Dashboard" data-tip="Dashboard">
        <img src="{{ asset('images/rich-mount-mark.png') }}" alt="Rich Mount Business Suite" width="48" height="39">
    </a>

    <div class="gsearch" id="gsearch">
        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
        <input id="globalSearch" type="search" placeholder="Search across Leads, Projects, Quotes, Expenses..." autocomplete="off" aria-label="Global search">
        <div class="gs-results" id="gsResults" hidden></div>
    </div>

    <div class="tb-right">
        {{-- Branch indicator / switcher --}}
        <div class="dropdown-wrap" style="position: relative;">
            <button class="tb-branch" id="branchBtn" type="button" data-tip="Switch branch" aria-haspopup="true" aria-expanded="false" onclick="toggleBranchMenu(event)">
                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-building"/></svg>
                <span id="branchLabel">{{ $branchLabel }}</span>
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-chevron-down"/></svg>
            </button>

            <div class="popover tb-pop" id="branchMenuPop" style="display: none;">
                <div class="pop-head" style="padding: 8px 12px 4px; font-size: 11px; font-weight: 700; color: var(--muted); text-transform: uppercase;">
                    Select Branch
                </div>

                <div style="padding: 4px;">
                    @if($authUser && ($authUser->all_branches || $authUser->isSuperAdmin() || $authUser->isAccountant()))
                    <form action="{{ route('branches.switch') }}" method="POST" data-no-loading="1" style="margin: 0;">
                        @csrf
                        <input type="hidden" name="branch_id" value="all">
                        <button type="submit" class="pop-item {{ $activeBranchId === 'all' ? 'active' : '' }}" style="background: none; border: none; width: 100%; cursor: pointer; text-align: left; display: flex; align-items: center; gap: 8px; padding: 8px 10px; border-radius: 6px; font-size: 13px; color: var(--text);">
                            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-globe"/></svg>
                            <span style="flex: 1; font-weight: {{ $activeBranchId === 'all' ? '600' : 'normal' }};">All Branches</span>
                            @if($activeBranchId === 'all')
                            <svg class="ic sm" style="color: var(--primary, #941C3C); width: 16px; height: 16px;" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>
                            @endif
                        </button>
                    </form>
                    <div class="pop-div" style="height: 1px; background: var(--line, #e2e8f0); margin: 4px 0;"></div>
                    @endif

                    @foreach($allBranches as $b)
                        @if($authUser && $authUser->canAccessBranch($b->id))
                        <form action="{{ route('branches.switch') }}" method="POST" data-no-loading="1" style="margin: 0;">
                            @csrf
                            <input type="hidden" name="branch_id" value="{{ $b->id }}">
                            <button type="submit" class="pop-item {{ (string)$activeBranchId === (string)$b->id ? 'active' : '' }}" style="background: none; border: none; width: 100%; cursor: pointer; text-align: left; display: flex; align-items: center; gap: 8px; padding: 8px 10px; border-radius: 6px; font-size: 13px; color: var(--text);">
                                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-building"/></svg>
                                <span style="flex: 1;">
                                    <strong style="display: block; font-size: 13px; font-weight: {{ (string)$activeBranchId === (string)$b->id ? '600' : 'normal' }};">{{ $b->name }}</strong>
                                    <small style="color: var(--muted); font-size: 11px;">{{ $b->code }} &bull; {{ $b->country }}</small>
                                </span>
                                @if((string)$activeBranchId === (string)$b->id)
                                <svg class="ic sm" style="color: var(--primary, #941C3C); width: 16px; height: 16px;" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>
                                @endif
                            </button>
                        </form>
                        @endif
                    @endforeach
                </div>

                @can('branches.view')
                <div class="pop-div" style="height: 1px; background: var(--line, #e2e8f0); margin: 4px 0;"></div>
                <div style="padding: 4px;">
                    <a class="pop-item" href="{{ route('branches.index') }}" style="text-decoration: none; font-size: 12px; color: var(--primary, #941C3C); display: flex; align-items: center; gap: 8px; padding: 6px 10px;">
                        <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-settings"/></svg>
                        <span>Manage Branches</span>
                    </a>
                </div>
                @endcan
            </div>
        </div>

        {{-- Mobile search trigger --}}
        <button class="tb-btn only-mobile" id="searchToggle" aria-label="Search" data-tip="Search">
            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
        </button>

        {{-- Notifications --}}
        <div class="dropdown-wrap" style="position: relative;">
            <button class="tb-btn" id="notifBtn" type="button" aria-label="Notifications" data-tip="Notifications" aria-haspopup="true" aria-expanded="false" onclick="toggleNotifMenu(event)">
                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-bell"/></svg>
                <span class="badge {{ $unreadNotifCount === 0 ? 'zero' : '' }}" id="notifCount" style="{{ $unreadNotifCount === 0 ? 'display: none;' : '' }}">{{ $unreadNotifCount }}</span>
            </button>

            <div class="popover tb-pop notif-pop" id="notifMenuPop" style="display: none;">
                <div class="notif-head">
                    <div class="notif-head-title">
                        <strong>Notifications</strong>
                        <span class="notif-new" id="notifNewPill" @if($unreadNotifCount === 0) hidden @endif>{{ $unreadNotifCount }} new</span>
                    </div>
                    <form id="notifReadAllForm" action="{{ route('notifications.readAll') }}" method="POST" @if($unreadNotifCount === 0) hidden @endif>
                        @csrf
                        <button type="submit" class="notif-readall">
                            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>
                            Mark all as read
                        </button>
                    </form>
                </div>

                <div class="notif-list" id="notifList">
                    @forelse($recentNotifications as $n)
                        @php
                            $nData = $n->data;
                            $isUnread = is_null($n->read_at);
                            $icName = match($nData['type'] ?? '') {
                                'lead' => 'users',
                                'quote' => 'file-text',
                                'transfer' => 'refresh',
                                'expense' => 'nav-expenses',
                                default => 'bell',
                            };
                        @endphp
                        {{-- same markup as renderNotifList() below, which redraws the list when it changes --}}
                        <form class="notif-form" action="{{ route('notifications.read', $n->id) }}" method="POST">
                            @csrf
                            <button type="submit" class="notif n-{{ $nData['type'] ?? 'lead' }} {{ $isUnread ? 'unread' : '' }}">
                                <span class="n-ic">
                                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-{{ $icName }}"/></svg>
                                </span>
                                <span class="n-body">
                                    <span class="n-top">
                                        <strong class="n-title">{{ $nData['title'] ?? 'Notification' }}</strong>
                                        <small class="n-time">{{ $n->created_at->diffForHumans() }}</small>
                                    </span>
                                    <span class="n-text">{{ $nData['text'] ?? '' }}</span>
                                </span>
                            </button>
                        </form>
                    @empty
                        <div class="notif-empty">
                            <span class="notif-empty-ic"><svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-bell"/></svg></span>
                            <strong>You're all caught up</strong>
                            <small>New notifications will show up here.</small>
                        </div>
                    @endforelse
                </div>
            </div>
        </div>

        {{-- User Profile Menu --}}
        @if($authUser)
        @php
            $impersonatorId = session('impersonator_super_admin_id');
            $impersonatorAdmin = ($impersonatorId && ! $authUser->isSuperAdmin())
                ? \App\Models\User::where('is_active', true)->find($impersonatorId)
                : null;
            if ($impersonatorAdmin && ! $impersonatorAdmin->isSuperAdmin()) {
                $impersonatorAdmin = null;
            }
        @endphp
        @if($impersonatorAdmin)
            <form action="{{ route('auth.switch-back') }}" method="POST" style="margin: 0;">
                @csrf
                {{-- phones show only the icon; the full wording is also in the account menu below --}}
                <button type="submit" class="btn btn-soft btn-sm tb-return" id="topbarReturnAdminBtn" title="Return to Super Admin ({{ $impersonatorAdmin->name }})" aria-label="Return to Admin">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-log-out"/></svg>
                    <span>Return to Admin</span>
                </button>
            </form>
        @endif
        <div class="dropdown-wrap" style="position: relative;">
            <button class="tb-user" id="userBtn" type="button" data-tip="My account" aria-haspopup="true" aria-expanded="false" onclick="toggleUserMenu(event)">
                <span class="tb-avatar" id="userAvatar" aria-hidden="true" data-role="{{ $authUser->role_name }}">@include('partials.avatar-face', ['faceUser' => $authUser])</span>
                <span class="tb-user-text">
                    <strong id="userName">{{ $authUser->name }}</strong>
                    <small id="userRole">{{ $authUser->role_label }}</small>
                </span>
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-chevron-down"/></svg>
            </button>

            <div class="popover tb-pop user-pop" id="userMenuPop" style="display: none;">
                <div class="pop-user" style="display: flex; align-items: center; gap: 10px; padding: 10px 12px; border-bottom: 1px solid var(--line, #e2e8f0);">
                    <span class="tb-avatar lg" data-role="{{ $authUser->role_name }}" style="width: 38px; height: 38px; border-radius: 50%; display: grid; place-items: center; font-weight: 700; font-size: 13px; flex-shrink: 0;">@include('partials.avatar-face', ['faceUser' => $authUser])</span>
                    <div style="overflow: hidden; flex: 1;">
                        <strong style="display: block; font-size: 13.5px; color: var(--text, #1e293b); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">{{ $authUser->name }}</strong>
                        <small style="display: block; font-size: 11.5px; color: var(--muted, #64748b); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">{{ $authUser->email }}</small>
                        <span class="role-chip" style="margin-top: 4px; display: inline-block; font-size: 11px; padding: 2px 8px; border-radius: 999px; background: rgba(148, 28, 60, 0.1); color: #941C3C; font-weight: 600;">{{ $authUser->role_label }}</span>
                    </div>
                </div>

                <div style="padding: 4px;">
                    @if($impersonatorAdmin)
                    <form action="{{ route('auth.switch-back') }}" method="POST" style="margin: 0;">
                        @csrf
                        <button type="submit" class="pop-item" style="background: none; border: none; width: 100%; cursor: pointer; color: var(--primary, #941C3C); font-weight: 600;">
                            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-log-out"/></svg>
                            <span>Return to Admin ({{ $impersonatorAdmin->name }})</span>
                        </button>
                    </form>
                    @endif
                    <a class="pop-item" href="{{ route('profile.edit') }}" style="text-decoration: none;">
                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-user"/></svg>
                        <span>My Profile</span>
                    </a>
                    @can('settings.view')
                    <a class="pop-item" href="{{ route('settings.index') }}" style="text-decoration: none;">
                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-settings"/></svg>
                        <span>Settings</span>
                    </a>
                    @endcan
                </div>

                <div class="pop-div" style="height: 1px; background: var(--line, #e2e8f0); margin: 4px 0;"></div>

                <div style="padding: 4px;">
                    <form action="{{ route('logout') }}" method="POST" style="margin: 0;">
                        @csrf
                        <button type="submit" class="pop-item danger" style="background: none; border: none; width: 100%; cursor: pointer;">
                            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-log-out"/></svg>
                            <span>Sign Out</span>
                        </button>
                    </form>
                </div>
            </div>
        </div>
        @endif
    </div>
</header>

<script>
    function toggleBranchMenu(e) {
        if (e) {
            e.preventDefault();
            e.stopPropagation();
        }
        var pop = document.getElementById('branchMenuPop');
        var btn = document.getElementById('branchBtn');
        var userPop = document.getElementById('userMenuPop');
        var notifPop = document.getElementById('notifMenuPop');
        if (userPop) userPop.style.display = 'none';
        if (notifPop) notifPop.style.display = 'none';
        if (!pop) return;
        var isVisible = pop.style.display === 'block';
        pop.style.display = isVisible ? 'none' : 'block';
        if (btn) btn.setAttribute('aria-expanded', !isVisible);
    }

    function toggleUserMenu(e) {
        if (e) {
            e.preventDefault();
            e.stopPropagation();
        }
        var pop = document.getElementById('userMenuPop');
        var btn = document.getElementById('userBtn');
        var branchPop = document.getElementById('branchMenuPop');
        var notifPop = document.getElementById('notifMenuPop');
        if (branchPop) branchPop.style.display = 'none';
        if (notifPop) notifPop.style.display = 'none';
        if (!pop) return;
        var isVisible = pop.style.display === 'block';
        pop.style.display = isVisible ? 'none' : 'block';
        if (btn) btn.setAttribute('aria-expanded', !isVisible);
    }

    function toggleNotifMenu(e) {
        if (e) {
            e.preventDefault();
            e.stopPropagation();
        }
        var pop = document.getElementById('notifMenuPop');
        var btn = document.getElementById('notifBtn');
        var branchPop = document.getElementById('branchMenuPop');
        var userPop = document.getElementById('userMenuPop');
        if (branchPop) branchPop.style.display = 'none';
        if (userPop) userPop.style.display = 'none';
        if (!pop) return;
        var isVisible = pop.style.display === 'block';
        pop.style.display = isVisible ? 'none' : 'block';
        if (btn) btn.setAttribute('aria-expanded', !isVisible);
    }

    document.addEventListener('click', function(e) {
        var btn = document.getElementById('userBtn');
        var pop = document.getElementById('userMenuPop');
        if (pop && pop.style.display === 'block') {
            if (!pop.contains(e.target) && (!btn || !btn.contains(e.target))) {
                pop.style.display = 'none';
                if (btn) btn.setAttribute('aria-expanded', 'false');
            }
        }

        var bBtn = document.getElementById('branchBtn');
        var bPop = document.getElementById('branchMenuPop');
        if (bPop && bPop.style.display === 'block') {
            if (!bPop.contains(e.target) && (!bBtn || !bBtn.contains(e.target))) {
                bPop.style.display = 'none';
                if (bBtn) bBtn.setAttribute('aria-expanded', 'false');
            }
        }

        var nBtn = document.getElementById('notifBtn');
        var nPop = document.getElementById('notifMenuPop');
        if (nPop && nPop.style.display === 'block') {
            if (!nPop.contains(e.target) && (!nBtn || !nBtn.contains(e.target))) {
                nPop.style.display = 'none';
                if (nBtn) nBtn.setAttribute('aria-expanded', 'false');
            }
        }
    });

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            var pop = document.getElementById('userMenuPop');
            var btn = document.getElementById('userBtn');
            if (pop && pop.style.display === 'block') {
                pop.style.display = 'none';
                if (btn) btn.setAttribute('aria-expanded', 'false');
            }

            var bPop = document.getElementById('branchMenuPop');
            var bBtn = document.getElementById('branchBtn');
            if (bPop && bPop.style.display === 'block') {
                bPop.style.display = 'none';
                if (bBtn) bBtn.setAttribute('aria-expanded', 'false');
            }

            var nPop = document.getElementById('notifMenuPop');
            var nBtn = document.getElementById('notifBtn');
            if (nPop && nPop.style.display === 'block') {
                nPop.style.display = 'none';
                if (nBtn) nBtn.setAttribute('aria-expanded', 'false');
            }
        }
    });

    var knownNotifIds = new Set(@json($recentNotifications->pluck('id')->values()));
    var lastNotifPayloadKey = '';
    var notifPollInFlight = false;
    var notifReadUrlTpl = @json(route('notifications.read', '__NOTIF_ID__', false));

    /*
     * Notification chime: a short two-note sound made with the Web Audio API (no audio file).
     * Browsers only allow sound after the user has interacted with the page, so the audio context is
     * unlocked on the first click / key press. With several tabs open, only one tab chimes per new notification.
     */
    var notifAudioCtx = null;
    function unlockNotifAudio() {
        var AudioCtx = window.AudioContext || window.webkitAudioContext;
        if (!AudioCtx) return;
        if (!notifAudioCtx) notifAudioCtx = new AudioCtx();
        if (notifAudioCtx.state === 'suspended') notifAudioCtx.resume();
    }
    ['pointerdown', 'keydown'].forEach(function (evt) {
        document.addEventListener(evt, unlockNotifAudio, { once: true, capture: true });
    });

    function playNotifChime() {
        if (!notifAudioCtx || notifAudioCtx.state !== 'running') return;
        try {
            var now = Date.now();
            if (now - Number(localStorage.getItem('rm-notif-chime-at') || 0) < 2500) return;
            localStorage.setItem('rm-notif-chime-at', String(now));
        } catch (e) {}

        var start = notifAudioCtx.currentTime;
        [[880, 0], [1318.5, 0.13]].forEach(function (note) {
            var osc = notifAudioCtx.createOscillator();
            var gain = notifAudioCtx.createGain();
            osc.type = 'sine';
            osc.frequency.value = note[0];
            gain.gain.setValueAtTime(0.0001, start + note[1]);
            gain.gain.exponentialRampToValueAtTime(0.22, start + note[1] + 0.02);
            gain.gain.exponentialRampToValueAtTime(0.0001, start + note[1] + 0.35);
            osc.connect(gain).connect(notifAudioCtx.destination);
            osc.start(start + note[1]);
            osc.stop(start + note[1] + 0.4);
        });
    }

    function escNotifHtml(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function notifIconName(type) {
        switch (type) {
            case 'lead': return 'users';
            case 'quote': return 'file-text';
            case 'transfer': return 'refresh';
            case 'expense': return 'nav-expenses';
            default: return 'bell';
        }
    }

    function renderNotifList(items) {
        var listEl = document.getElementById('notifList');
        if (!listEl) return;

        if (!items || !items.length) {
            listEl.innerHTML = '<div class="notif-empty">'
                + '<span class="notif-empty-ic"><svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-bell"/></svg></span>'
                + '<strong>You\'re all caught up</strong><small>New notifications will show up here.</small></div>';
            return;
        }

        var token = window.csrfToken || document.querySelector('meta[name="csrf-token"]')?.content || '';
        var frag = document.createDocumentFragment();

        items.forEach(function (n) {
            var form = document.createElement('form');
            form.method = 'POST';
            form.action = notifReadUrlTpl.replace('__NOTIF_ID__', encodeURIComponent(n.id));
            form.className = 'notif-form';

            var csrf = document.createElement('input');
            csrf.type = 'hidden';
            csrf.name = '_token';
            csrf.value = token;
            form.appendChild(csrf);

            var btn = document.createElement('button');
            btn.type = 'submit';
            btn.className = 'notif n-' + (n.type || 'lead') + (n.unread ? ' unread' : '');

            var icSpan = document.createElement('span');
            icSpan.className = 'n-ic';
            icSpan.innerHTML = '<svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-' + escNotifHtml(notifIconName(n.type)) + '"/></svg>';

            var bodySpan = document.createElement('span');
            bodySpan.className = 'n-body';

            var topEl = document.createElement('span');
            topEl.className = 'n-top';

            var titleEl = document.createElement('strong');
            titleEl.className = 'n-title';
            titleEl.textContent = n.title || 'Notification';

            var timeEl = document.createElement('small');
            timeEl.className = 'n-time';
            timeEl.textContent = n.created_at || '';

            var textEl = document.createElement('span');
            textEl.className = 'n-text';
            textEl.textContent = n.text || '';

            topEl.appendChild(titleEl);
            topEl.appendChild(timeEl);
            bodySpan.appendChild(topEl);
            bodySpan.appendChild(textEl);
            btn.appendChild(icSpan);
            btn.appendChild(bodySpan);
            form.appendChild(btn);
            frag.appendChild(form);
        });

        listEl.replaceChildren(frag);
    }

    function refreshNotifications() {
        if (notifPollInFlight) return;
        notifPollInFlight = true;
        fetch('{{ route('notifications.index', [], false) }}', {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        })
        .then(function(r) { return r.ok ? r.json() : null; })
        .then(function(res) {
            if (!res || !res.success) return;
            var badge = document.getElementById('notifCount');
            if (badge) {
                badge.textContent = res.unread_count;
                if (res.unread_count > 0) {
                    badge.classList.remove('zero');
                    badge.style.display = '';
                } else {
                    badge.classList.add('zero');
                    badge.style.display = 'none';
                }
            }
            var readAllForm = document.getElementById('notifReadAllForm');
            if (readAllForm) {
                readAllForm.hidden = !(res.unread_count > 0);
            }
            var newPill = document.getElementById('notifNewPill');
            if (newPill) {
                newPill.textContent = res.unread_count + ' new';
                newPill.hidden = !(res.unread_count > 0);
            }

            var items = Array.isArray(res.notifications) ? res.notifications : [];
            var hasNewUnread = false;
            items.forEach(function (n) {
                if (n.unread && !knownNotifIds.has(n.id)) {
                    knownNotifIds.add(n.id);
                    hasNewUnread = true;
                    if (n.type === 'transfer' && typeof window.showToast === 'function') {
                        window.showToast(
                            escNotifHtml((n.title || 'Transfer update') + (n.text ? ' — ' + n.text : '')),
                            /reject/i.test(n.title || '') ? 'error' : 'ok'
                        );
                    }
                } else {
                    knownNotifIds.add(n.id);
                }
            });
            if (hasNewUnread) playNotifChime();

            var payloadKey = res.unread_count + '|' + items.map(function (n) { return n.id + ':' + (n.unread ? 1 : 0); }).join(',');
            if (payloadKey !== lastNotifPayloadKey) {
                lastNotifPayloadKey = payloadKey;
                renderNotifList(items);
            }

            window.dispatchEvent(new CustomEvent('rm:live-sync', { detail: res }));
        })
        .catch(function() {})
        .finally(function() {
            notifPollInFlight = false;
        });
    }
    setInterval(function () {
        if (document.visibilityState === 'visible') refreshNotifications();
    }, 3000);
    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'visible') refreshNotifications();
    });
    window.addEventListener('focus', refreshNotifications);
</script>
