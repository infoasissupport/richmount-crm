<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Rich Mount Business Suite</title>
    <link rel="icon" href="{{ asset('images/rich-mount-mark.png') }}" type="image/png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/style.css') }}?v={{ @filemtime(public_path('css/style.css')) }}">
</head>
<body>
<div class="login login-split" id="login">
    <div class="ls-frame">
        <section class="ls-hero" aria-label="About Rich Mount Business Suite">
            <div class="ls-brand">
                <span class="ls-logo">
                    <img src="{{ asset('images/rich-mount-mark.png') }}" alt="Rich Mount Logo" width="64" height="52">
                </span>
                <div>
                    <strong><span>RICH</span> MOUNT <em>BUSINESS SUITE</em></strong>
                </div>
            </div>
        </section>

        <form class="ls-card" id="loginForm" method="POST" action="{{ route('login') }}">
            @csrf
            <h2>Welcome Back</h2>
            <p class="ls-sub">Sign in to your account to continue</p>

            @if($errors->any())
                <div class="ls-error" role="alert">
                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-alert"/></svg>
                    <span>{{ $errors->first() }}</span>
                </div>
            @endif

            <label class="ls-field">
                <span class="ls-label">Email Address</span>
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
                    <span>Keep me signed in</span>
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
