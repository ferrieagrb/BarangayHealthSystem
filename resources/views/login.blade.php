<!DOCTYPE html>
<html lang="en">
<head>
@include('partials.security-runtime')
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Barangay Amuyong - Health Information System</title>
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <!-- FontAwesome for modern icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" integrity="sha384-iw3OoTErCYJJB9mCa8LNS2hbsQ7M3C0EpIsO/H5+EGAkPGc6rk+V8i04oW/K5xq0" crossorigin="anonymous">
    <link rel="stylesheet" href="{{ asset('css/login.css') }}?v={{ filemtime(public_path('css/login.css')) }}">
@include('partials.favicon')
@include('partials.button-action-assets')
@include('partials.input-autocomplete-assets')
</head>
<body id="appActionControls">
@include('partials.global-loader')

    <div class="login-card">
        <div class="top-nav">
            <a href="{{ route('landing') }}" class="back-home">
                <i class="fa-solid fa-arrow-left"></i> Home Page
            </a>
        </div>

        <div class="welcome-header">
            <img src="{{ \App\Models\SystemSetting::logoUrl() }}" alt="Barangay Amuyong Logo" class="logo" height="100" width="100">
            <h2>Barangay Amuyong<br><span style="font-size: 1.1rem; font-weight: 500; color: #64748b;">Health Information System</span></h2>
            <p>{{ config('auth.login_email_verification') ? 'Sign in with your password, then use the email approval or verification code.' : 'Sign in with your username or email and password.' }}</p>
        </div>

        <form action="{{ route('login.submit') }}" method="POST" data-browser-autocomplete="allow">
            @csrf  
            @if ($errors->any())
                <div class="alert-error" role="alert">{{ $errors->first() }}</div>
            @endif
            
            @if (session('error'))
                <div class="alert-error">
                    <i class="fa-solid fa-circle-exclamation"></i>
                    <span>{{ session('error') }}</span>
                </div>
            @endif

            @if (session('status'))
                <div class="alert-success">
                    <i class="fa-solid fa-circle-check"></i>
                    <span>{{ session('status') }}</span>
                </div>
            @endif
            
            <div class="input-group">
                <label for="Username">Username or Email</label>
                <div class="input-field-wrapper">
                    <i class="fa-regular fa-user"></i>
                    <input type="text" id="Username" placeholder="Enter your username" name="Username" autocomplete="username" required>
                </div>
            </div>

            <div class="input-group">
                <div class="password-label">
                    <label for="Password">Password</label>
                    <a href="{{ route('password.request') }}" class="forgot-password">Forgot password?</a>
                </div>
                <div class="input-field-wrapper">
                    <i class="fa-lock fa-solid"></i>
                    <input type="password" id="Password" placeholder="Enter your password" name="Password" autocomplete="current-password" required>
                </div>
            </div>

            <button type="submit" class="submit-btn" data-ui-action="primary">
                <span>Sign In</span>
                <i class="fa-solid fa-arrow-right"></i>
            </button>
        </form>

        <div class="portal-footer">
            <p>&copy; 2026 Barangay Amuyong. All rights reserved.</p>
        </div>
    </div> 

<script nonce="{{ request()->attributes->get('csp_nonce') }}" src="{{ asset('js/password-toggle.js') . '?v=' . filemtime(public_path('js/password-toggle.js')) }}"></script>
</body>
</html>
