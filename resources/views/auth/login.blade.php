<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign In · Rich Mount ERP</title>
    <link rel="icon" href="{{ asset('images/rich-mount-logo.png') }}" type="image/png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/style.css') }}?v={{ @filemtime(public_path('css/style.css')) }}">
</head>
<body>
<div class="login login-split" id="login">
    <div class="ls-frame">
        <section class="ls-hero" aria-label="About Rich Mount ERP">
            <div class="ls-brand">
                <span class="ls-logo">
                    <img src="{{ asset('images/rich-mount-logo.png') }}" alt="Rich Mount Logo" width="64" height="49">
                </span>
                <div>
                    <strong>RICH MOUNT <em>ERP</em></strong>
                    <small>Contracting &amp; Interiors Management Platform</small>
                </div>
            </div>

            <h1>
                Smart Business
                <span>Management</span>
                for Every Project
            </h1>
            <p class="ls-lead">Manage leads, quotations, projects and finances in one powerful platform.</p>

            <ul class="ls-features">
                <li>
                    <span class="ls-feature-ic"><svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-users"/></svg></span>
                    Lead Management
                </li>
                <li>
                    <span class="ls-feature-ic"><svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-file-text"/></svg></span>
                    Quotations
                </li>
                <li>
                    <span class="ls-feature-ic"><svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-hard-hat"/></svg></span>
                    Project Tracking
                </li>
                <li>
                    <span class="ls-feature-ic"><svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-bar-chart"/></svg></span>
                    Reports &amp; Analytics
                </li>
            </ul>

            <div class="ls-secure">
                <span class="ls-secure-ic"><svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-shield"/></svg></span>
                <div>
                    <strong>Secure &amp; Reliable Platform</strong>
                    <small>Built for contracting &amp; interiors businesses</small>
                </div>
            </div>
        </section>

        <form class="ls-card" id="loginForm" method="POST" action="{{ route('login') }}">
            @csrf
            <span class="ls-badge"><i></i>Welcome back!</span>
            <h2>Sign in</h2>
            <p class="ls-sub">Please enter your credentials to access your dashboard.</p>

            @if($errors->any())
                <div class="ls-error" role="alert">
                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-alert"/></svg>
                    <span>{{ $errors->first() }}</span>
                </div>
            @endif

            <label class="ls-field">
                <span class="ls-label">Email</span>
                <span class="ls-input">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-mail"/></svg>
                    <input type="email" name="email" id="loginEmail" value="{{ old('email') }}" placeholder="Enter your email" required autocomplete="email" autofocus>
                </span>
            </label>

            <label class="ls-field">
                <span class="ls-label">Password</span>
                <span class="ls-input">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-lock"/></svg>
                    <input type="password" name="password" id="loginPassword" value="" placeholder="Enter your password" required autocomplete="current-password">
                    <button class="password-toggle" type="button" data-password-toggle="loginPassword" aria-label="Show password" aria-pressed="false">
                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-eye"/><path class="password-toggle-slash" d="m4 4 16 16"/></svg>
                    </button>
                </span>
            </label>

            <div class="ls-row">
                <label class="ls-check">
                    <input type="checkbox" name="remember" value="1" checked>
                    <span>Remember me</span>
                </label>
                <a href="#" class="ls-link" onclick="event.preventDefault(); alert('Please contact your administrator to reset credentials.')">Forgot password?</a>
            </div>

            <button class="ls-submit" type="submit">
                Sign in
                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-arrow-right"/></svg>
            </button>

            @if($canRegisterSuperAdmin ?? false)
            <div class="ls-foot">
                Don't have an account?
                <a href="{{ route('register') }}" class="ls-link">Sign up as Super Admin</a>
            </div>
            @endif
        </form>
    </div>
</div>

<script src="{{ asset('js/icons.js') }}?v={{ @filemtime(public_path('js/icons.js')) }}"></script>
<script>
    document.querySelectorAll('[data-password-toggle]').forEach((toggle) => {
        const password = document.getElementById(toggle.dataset.passwordToggle);

        toggle.addEventListener('click', () => {
            const isVisible = password.type === 'text';
            password.type = isVisible ? 'password' : 'text';
            toggle.setAttribute('aria-pressed', String(!isVisible));
            toggle.setAttribute('aria-label', isVisible ? 'Show password' : 'Hide password');
        });
    });
</script>
</body>
</html>
