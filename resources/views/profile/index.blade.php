@extends('layouts.app')

@section('title', 'My Profile')
@section('page_id', 'profile')

@section('breadcrumbs')
    <svg class="ic sep" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-chevron-right"/></svg>
    <span class="crumb current">My Profile</span>
@endsection

@section('content')
<section class="page-head" id="pageHead">
    <div>
        @include('partials.page-back')
        <h1>My Profile</h1>
    </div>
</section>

{{-- layout: .pf-* rules in style.css (two columns on desktop, one column below 1200px) --}}
@php
    $showSwitchCard = auth()->user()?->isSuperAdmin() || isset($impersonatorAdmin);
@endphp
<div class="dash-scroll">
    <div class="pf-grid {{ $showSwitchCard ? '' : 'is-single' }}">
        <div class="pf-main">
            {{-- Profile summary --}}
            <section class="card pf-hero" id="profileCard">
                <div class="pf-id">
                    <span class="tb-avatar xl pf-avatar" data-role="{{ $user->role_name }}">@include('partials.avatar-face', ['faceUser' => $user])</span>
                    <div class="pf-who">
                        <h2>{{ $user->name }}</h2>
                        <p>{{ $user->email }}</p>
                        <div class="pf-photo-actions">
                            <form action="{{ route('profile.photo.update') }}" method="POST" enctype="multipart/form-data">
                                @csrf
                                @method('PUT')
                                <label class="btn btn-primary btn-sm">
                                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-upload"/></svg>
                                    {{ $user->photo_path ? 'Change Photo' : 'Add Photo' }}
                                    <input type="file" name="photo" id="profilePhoto" class="pf-photo-input" accept="image/jpeg,image/png,image/webp" data-plain>
                                </label>
                            </form>
                            @if($user->photo_path)
                                <form action="{{ route('profile.photo.destroy') }}" method="POST" data-confirm="Your profile picture will be removed and your initials shown instead." data-confirm-title="Remove photo?" data-confirm-ok="Remove" data-confirm-tone="danger">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn btn-ghost btn-sm" type="submit">Remove</button>
                                </form>
                            @elseif(! empty($impersonatorAdmin))
        {{-- Return to Super Admin when previewing another profile --}}
        <section class="card pf-switch" id="returnAdminCard">
            <header class="card-head">
                <h2>Super Admin Session</h2>
            </header>
            <div class="user-switch" style="padding: 14px;">
                <div class="us-item is-current">
                    <span class="tb-avatar sm" data-role="super_admin">@include('partials.avatar-face', ['faceUser' => $impersonatorAdmin])</span>
                    <div>
                        <strong>{{ $impersonatorAdmin->name }}</strong>
                        <small><span class="us-role">{{ $impersonatorAdmin->role_label }}</span><span class="us-email">{{ $impersonatorAdmin->email }}</span></small>
                    </div>
                    <form action="{{ route('auth.switch-back') }}" method="POST">
                        @csrf
                        <button type="submit" class="btn btn-primary btn-sm" id="returnToAdminBtn">
                            <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-log-out"/></svg>
                            <span class="us-btn-label">Switch Back</span>
                        </button>
                    </form>
                </div>
            </div>
        </section>
        @endif
                        </div>
                    </div>
                    <span class="role-chip pf-role">{{ $user->role_label }}</span>
                </div>

                <dl class="pf-stats">
                    <div class="pf-stat">
                        <dt>Branch Access</dt>
                        <dd>{{ $user->all_branches ? 'All Branches' : ($user->branch?->name ?? 'Unassigned') }}</dd>
                    </div>
                    <div class="pf-stat">
                        <dt>Cash in Hand</dt>
                        <dd>AED {{ number_format($user->cash_balance, 2) }}</dd>
                    </div>
                    <div class="pf-stat">
                        <dt>Phone</dt>
                        <dd>{{ $user->phone ?: 'Not set' }}</dd>
                    </div>
                    <div class="pf-stat">
                        <dt>Permissions</dt>
                        <dd>{{ $permissions->count() }} active</dd>
                    </div>
                </dl>

                <div class="pf-secure">
                    <span class="pill pill-green"><i></i>HTTPS &amp; Encrypted Sessions</span>
                </div>
            </section>

            <div class="pf-forms">
                {{-- Contact details --}}
                <section class="card pf-form-card">
                    <header class="card-head">
                        <h2>Contact Details</h2>
                    </header>
                    <form action="{{ route('profile.update') }}" method="POST" class="pf-form">
                        @csrf
                        @method('PUT')
                        <label class="field">
                            <span class="field-label">Name</span>
                            <input name="name" value="{{ old('name', $user->name) }}" required autocomplete="name">
                        </label>
                        <label class="field">
                            <span class="field-label">Phone</span>
                            <input name="phone" value="{{ old('phone', $user->phone) }}" placeholder="+971 50 000 0000" autocomplete="tel">
                        </label>
                        <div class="pf-form-foot">
                            <button class="btn btn-primary" type="submit">
                                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>
                                Save Contact Info
                            </button>
                        </div>
                    </form>
                </section>

                {{-- Change password --}}
                <section class="card pf-form-card">
                    <header class="card-head">
                        <h2>Change Password</h2>
                    </header>
                    <form action="{{ route('profile.password') }}" method="POST" class="pf-form">
                        @csrf
                        @method('PUT')
                        <label class="field">
                            <span class="field-label">Current Password</span>
                            <input name="current_password" type="password" required autocomplete="current-password">
                        </label>
                        <label class="field">
                            <span class="field-label">New Password</span>
                            <input name="password" type="password" required autocomplete="new-password" minlength="6" placeholder="Min 6 characters">
                        </label>
                        <label class="field">
                            <span class="field-label">Confirm New Password</span>
                            <input name="password_confirmation" type="password" required autocomplete="new-password">
                        </label>
                        <div class="pf-form-foot">
                            <button class="btn btn-primary" type="submit">
                                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>
                                Update Password
                            </button>
                        </div>
                    </form>
                </section>
            </div>
        </div>

        @if(auth()->user()?->isSuperAdmin())
        {{-- Fast Switch User (Super Admin only) --}}
        <section class="card pf-switch">
            <header class="card-head">
                <h2>Switch Demo Role</h2>
            </header>
            <div class="user-switch" id="userSwitch">
                @foreach($demoUsers as $du)
                    <div class="us-item {{ auth()->id() === $du->id ? 'is-current' : '' }}">
                        <span class="tb-avatar sm" data-role="{{ $du->role_name }}">@include('partials.avatar-face', ['faceUser' => $du])</span>
                        <div>
                            <strong>{{ $du->name }}</strong>
                            <small><span class="us-role">{{ $du->role_label }}</span><span class="us-email">{{ $du->email }}</span></small>
                        </div>
                        @if(auth()->id() === $du->id)
                            <span class="pill pill-green">Current</span>
                        @else
                            <form action="{{ route('auth.switch-user') }}" method="POST">
                                @csrf
                                <input type="hidden" name="user_id" value="{{ $du->id }}">
                                <button type="submit" class="btn btn-ghost btn-sm" data-tip="Sign in as {{ $du->name }}">
                                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-log-out"/></svg>
                                    <span class="us-btn-label">Sign in</span>
                                </button>
                            </form>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>
        @elseif(! empty($impersonatorAdmin))
        {{-- Return to Super Admin when previewing another profile --}}
        <section class="card pf-switch" id="returnAdminCard">
            <header class="card-head">
                <h2>Super Admin Session</h2>
            </header>
            <div class="user-switch" style="padding: 14px;">
                <div class="us-item is-current">
                    <span class="tb-avatar sm" data-role="super_admin">@include('partials.avatar-face', ['faceUser' => $impersonatorAdmin])</span>
                    <div>
                        <strong>{{ $impersonatorAdmin->name }}</strong>
                        <small><span class="us-role">{{ $impersonatorAdmin->role_label }}</span><span class="us-email">{{ $impersonatorAdmin->email }}</span></small>
                    </div>
                    <form action="{{ route('auth.switch-back') }}" method="POST">
                        @csrf
                        <button type="submit" class="btn btn-primary btn-sm" id="returnToAdminBtn">
                            <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-log-out"/></svg>
                            <span class="us-btn-label">Switch Back</span>
                        </button>
                    </form>
                </div>
            </div>
        </section>
        @endif
    </div>

    {{-- Permissions, grouped by module (leads.view → Leads: View) --}}
    @php
        $permissionGroups = $permissions
            ->sortBy('name')
            ->groupBy(fn ($perm) => \Illuminate\Support\Str::before($perm->name, '.'));
    @endphp
    <section class="card pf-perms">
        <header class="card-head">
            <h2>Active Permissions Assigned to My Role</h2>
            <span class="pill pill-primary">{{ $permissions->count() }}</span>
        </header>
        <div class="pf-perm-grid">
            @forelse($permissionGroups as $module => $modulePermissions)
                <div class="pf-perm-group">
                    <h3>{{ ucwords(str_replace('_', ' ', $module)) }}</h3>
                    <div class="pf-perm-chips">
                        @foreach($modulePermissions as $perm)
                            <span class="pf-chip" title="{{ $perm->name }}">
                                <svg class="ic xs" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>
                                {{ ucwords(str_replace('_', ' ', \Illuminate\Support\Str::after($perm->name, '.'))) }}
                            </span>
                        @endforeach
                    </div>
                </div>
            @empty
                <p class="pf-empty">No permissions assigned to this role.</p>
            @endforelse
        </div>
    </section>
</div>
@endsection

@push('scripts')
<script>
    // Profile picture: cropped to a centred square and shrunk here, so large phone photos stay under the upload limit
    document.getElementById('profilePhoto').addEventListener('change', function () {
        var input = this;
        var file = input.files[0];
        if (!file) return;

        var url = URL.createObjectURL(file);
        var send = function () { URL.revokeObjectURL(url); input.form.submit(); };
        var image = new Image();
        // not readable as a picture: send it as it is and let the server explain
        image.onerror = send;
        image.onload = function () {
            var side = Math.min(image.naturalWidth, image.naturalHeight);
            var size = Math.min(side, 512);
            var canvas = document.createElement('canvas');
            canvas.width = canvas.height = size;
            var context = canvas.getContext('2d');
            context.fillStyle = '#fff';
            context.fillRect(0, 0, size, size);
            context.drawImage(image, (image.naturalWidth - side) / 2, (image.naturalHeight - side) / 2, side, side, 0, 0, size, size);
            canvas.toBlob(function (blob) {
                if (blob) {
                    var picked = new DataTransfer();
                    picked.items.add(new File([blob], 'profile.jpg', { type: 'image/jpeg' }));
                    input.files = picked.files;
                }
                send();
            }, 'image/jpeg', 0.88);
        };
        image.src = url;
    });
</script>
@endpush
