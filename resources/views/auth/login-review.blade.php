<!DOCTYPE html>
<html lang="en">
<head>
@include('partials.security-runtime')
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Is This You? - BHEAMS</title>
    <link rel="stylesheet" href="{{ asset('css/verification.css') }}?v={{ filemtime(public_path('css/verification.css')) }}">
    @include('partials.favicon')
</head>
<body>
    <main class="verification-shell">
        @include('auth.partials.verification-brand')
        <section class="verification-card" aria-labelledby="review-title">
        <header class="verification-header">
            <div class="verification-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                    <path d="m12 3 8 3v6c0 5-5 8-8 10-3-2-8-5-8-10V6l8-3Z" />
                    <path d="m8.5 12 2.5 2.5 4.5-5" />
                </svg>
            </div>
            <p class="verification-eyebrow">Account security</p>
            <h1 id="review-title">Confirm your sign-in</h1>
            <p class="verification-description">Review this request to keep your account secure.</p>
        </header>
        <div class="verification-result">
        @if ($result === 'denied' || $challenge->denied_at)
            <div class="verification-alert verification-alert--success" role="status">This sign-in attempt has been blocked.</div>
            <p class="verification-description">If you did not try to sign in, reset your password now because someone entered your correct password.</p>
            <a class="verification-button" href="{{ route('password.request') }}">Reset my password</a>
        @elseif ($result === 'unavailable' || ! $challenge->isPending())
            <div class="verification-alert verification-alert--error" role="alert">This request has expired, was replaced, or has already been used. Start a new sign-in if needed.</div>
            <a class="verification-button verification-button--secondary" href="{{ route('login') }}">Back to sign in</a>
        @elseif ($result === 'approved')
            <div class="verification-alert verification-alert--success" role="status">You confirmed this sign-in.</div>
            <p class="verification-description">No code is needed. The browser where you entered your password will sign you in automatically.</p>
            @if ($canComplete ?? false)
                <form id="complete-sign-in" action="{{ route('login.confirmation.approved') }}" method="POST">
                    @csrf
                    <button class="verification-button" type="submit">Continue to my account</button>
                </form>
                <script nonce="{{ request()->attributes->get('csp_nonce') }}">document.getElementById('complete-sign-in').requestSubmit();</script>
            @else
                <p class="verification-note">Return to your original sign-in browser to continue.</p>
            @endif
        @else
            <p class="verification-description">Is this you trying to sign in?</p>
            <dl class="verification-details">
                <div><dt>Time &middot; Philippine time</dt><dd>{{ $challenge->created_at->copy()->timezone('Asia/Manila')->format('M j, Y g:i A') }}</dd></div>
                <div><dt>IP address</dt><dd>{{ $challenge->ip_address }}</dd></div>
                <div><dt>Browser / device</dt><dd>{{ $challenge->user_agent }}</dd></div>
            </dl>
            <form class="verification-form" action="{{ request()->fullUrl() }}" method="POST">
                @csrf
                <button class="verification-button" type="submit" name="decision" value="yes">Yes, this is me</button>
                <button class="verification-button verification-button--danger" type="submit" name="decision" value="no">No, this is not me</button>
            </form>
            <p class="verification-note">Choosing Yes signs in your original browser without a code. Choosing No blocks this attempt.</p>
        @endif
        </div>
        </section>
        <p class="verification-footer">BHEAMS &middot; Secure account verification</p>
    </main>
</body>
</html>
