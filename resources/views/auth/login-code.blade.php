<!DOCTYPE html>
<html lang="en">
<head>
@include('partials.security-runtime')
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Confirm Sign In - BHEAMS</title>
    <link rel="stylesheet" href="{{ asset('css/verification.css') }}?v={{ filemtime(public_path('css/verification.css')) }}">
    @include('partials.favicon')
</head>
<body>
    <main class="verification-shell">
        @include('auth.partials.verification-brand')
        <section class="verification-card" aria-labelledby="verification-title">
        <header class="verification-header">
            <div class="verification-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="3" y="5" width="18" height="14" rx="3" />
                    <path d="m4 7 8 6 8-6" />
                </svg>
            </div>
            <p class="verification-eyebrow">Verify your sign-in</p>
            <h1 id="verification-title">Check your email</h1>
            <p class="verification-description">We sent your verification options to<br><strong class="verification-email">{{ $email }}</strong></p>
        </header>
        @if ($approved)
            <div class="verification-alert verification-alert--success" role="status">Email confirmation received. Signing you in...</div>
        @endif
        @if (session('status'))
            <div class="verification-alert verification-alert--success" role="status">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div id="verification-error" class="verification-alert verification-alert--error" role="alert">{{ $errors->first() }}</div>
        @endif
        <form class="verification-form" action="{{ route('login.confirmation.verify') }}" method="POST">
            @csrf
            <div>
                <label class="verification-label" for="code">Verification code</label>
                <input class="verification-code" id="code" name="code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" placeholder="000000" aria-describedby="code-hint{{ $errors->any() ? ' verification-error' : '' }}" @if ($errors->has('code')) aria-invalid="true" @endif required autofocus>
                <p class="verification-hint" id="code-hint">Enter the 6-digit code. Valid for 10 minutes.</p>
            </div>
            <button class="verification-button" type="submit">Verify and sign in <span aria-hidden="true">&rarr;</span></button>
        </form>
        <div class="verification-divider">or approve through email</div>
        <div class="verification-alternative">
            <h2>Prefer to use the email link?</h2>
            <p>Choose <strong>Yes, this is me</strong> in your email. This page will sign you in automatically. No code needed.</p>
            <form action="{{ route('login.confirmation.approved') }}" method="POST">
                @csrf
                <button class="verification-button verification-button--secondary" type="submit">I've approved the email</button>
            </form>
        </div>
        <div class="verification-help">
            <p>No email yet? Check your spam folder.</p>
            <p>You can resend after 60 seconds.</p>
            <div class="verification-actions">
                <form action="{{ route('login.confirmation.resend') }}" method="POST">
                    @csrf
                    <button class="verification-link" type="submit">Resend email</button>
                </form>
                <span class="verification-action-divider" aria-hidden="true"></span>
                <form action="{{ route('login.confirmation.cancel') }}" method="POST">
                    @csrf
                    <button class="verification-link verification-link--muted" type="submit">Cancel sign-in</button>
                </form>
            </div>
        </div>
        </section>
        <p class="verification-footer">For your security, never share your verification code.</p>
    </main>
    <script nonce="{{ request()->attributes->get('csp_nonce') }}">
        // POST keeps session authentication out of link previews and GET requests.
        async function checkApproval() {
            try {
                const response = await fetch(@json(route('login.confirmation.approved')), {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) }
                });
                if (response.redirected) {
                    window.location.assign(response.url);
                    return;
                }
                if (response.ok || response.status === 422) {
                    const result = await response.json();
                    if (result.redirect) {
                        window.location.assign(result.redirect);
                        return;
                    }
                }
            } catch (error) {
                // A temporary connection failure should not interrupt code entry.
            }
            window.setTimeout(checkApproval, 3000);
        }
        checkApproval();
    </script>
</body>
</html>
