@php
    $user = auth()->user();
    // Get theme preference, default to 'light' if not set
    $currentTheme = ($user && $user->theme === 'dark') ? 'dark' : 'light';
    
    // Get font size preference, default to 'normal'
    $currentFontSize = ($user && $user->font_size) ? $user->font_size : 'normal';
@endphp
<!DOCTYPE html>
<html lang="en" class="theme-{{ $currentTheme }}" data-theme="{{ $currentTheme }}" data-font="{{ $currentFontSize }}">
<head>
@include('partials.security-runtime')
    <meta charset="UTF-8">
    <title>Dashboard</title>

    <link rel="stylesheet" href="{{ asset('css/layout.css') }}?v={{ filemtime(public_path('css/layout.css')) }}">
    <script nonce="{{ request()->attributes->get('csp_nonce') }}" src="{{ asset('js/ui-motion.js') }}" defer></script>
    <link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" integrity="sha384-42kyIPf7HDYLkGffmxDhSx/3Z/53wGBs3nD6wEFxsbeDc7rMO6mkYbkAcpRsnMU2" crossorigin="anonymous" rel='stylesheet'>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    @include('partials.favicon')
    @include('partials.pwa-meta')
    <link rel="stylesheet" href="{{ asset('css/admin/responsive.css') }}">
    <link rel="stylesheet" href="{{ asset('css/admin/admin-ui.css') }}">
    @include('partials.appearance-assets')
    <link rel="stylesheet" href="{{ asset('css/typography.css') }}?v={{ filemtime(public_path('css/typography.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/sidebar-scroll.css') }}?v={{ filemtime(public_path('css/sidebar-scroll.css')) }}">
    @include('partials.mobile-layout-assets')
    @yield('CSSown')
</head>

<body data-appearance-role="{{ auth()->user()->role }}" class="theme-{{ $currentTheme }} font-{{ $currentFontSize }}">
@include('partials.global-loader')
@yield('scripts')
<div class="dashboard">

    <!-- SIDEBAR -->
    <div class="sidebar" id="adminSidebar" role="navigation" aria-label="Primary navigation">

        <div class="top sidebar-header">
            <a class="sidebar-brand" href="/admin/home" aria-label="BHEAMS home">
                <img src="{{ asset('images/barangay-amuyong.png') }}" alt="">
                <span>BHEAMS</span>
            </a>
            <button type="button" class="topbutton sidebar-toggle" aria-label="Collapse sidebar" aria-controls="adminSidebar" aria-expanded="true">
                <i class="bx bx-chevron-left" aria-hidden="true"></i>
            </button>
        </div>

        <div class="sidebar-nav" tabindex="0" aria-label="Navigation links">
        <ul>
            <li>
                <a href="/admin/home">
                    <i class="bx bx-home-alt"></i>
                    <span class="nav-item">Home</span>
                </a>
            </li>

            <li>
                <a href="/admin/users">
                    <i class="bx bx-group"></i>
                    <span class="nav-item">Users</span>
                </a>
            </li>

            <li>
                <a href="/admin/analytics">
                    <i class="bx bx-bar-chart-alt-2"></i>
                    <span class="nav-item">Reports</span>
                </a>
            </li>

            <li>
                <a href="{{ route('admin.supplies') }}">
                    <i class="bx bx-package"></i>
                    <span class="nav-item">Supplies</span>
                </a>
            </li>

            <li>
                <a href="{{ route('admin.demographics') }}">
                    <i class="bx bx-pie-chart-alt-2"></i>
                    <span class="nav-item">Demographics</span>
                </a>
            </li>
            
            <li>
                <a href="{{ route('admin.permissions.index') }}">
                    <i class="bx bx-shield-quarter"></i>
                    <span class="nav-item">Permissions</span>
                </a>
            </li>
            
            <li>
                <a href="{{ route('admin.logs') }}">
                    <i class="bx bx-history"></i>
                    <span class="nav-item">Audit Logs</span>
                </a>
            </li>    

            <li>
                <a href="{{ route('admin.archive.index') }}">
                    <i class="bx bx-archive"></i>
                    <span class="nav-item">Archive</span>
                </a>
            </li>

        </ul>
        </div>

        <div class="sidebar-bottom" style="margin-top: auto; border-top: 1px solid rgba(255,255,255,0.1);">
            <ul style="list-style: none; padding: 0; margin: 0;">
                <li>
                    <a href="/settings">
                        <i class="bx bx-cog"></i>
                        <span class="nav-item">Settings</span>
                    </a>
                </li>
            </ul>
            @include('templates.partials.sidebar-account')
        </div>

    </div>

    <!-- MAIN -->
    <div class="main-content">
        <div class="top-bar" id="accountHeader">
            @include('templates.partials.mobile-menu-button')
            @include('templates.partials.mobile-account-brand', ['homeUrl' => route('admin.home'), 'roleLabel' => 'Admin'])
            <div class="header-user" style="margin-left:auto; font-weight:500; color:#334155;">{{ auth()->user()->name }}</div>
        </div>
        @yield('content')
    </div>

</div>

@include('templates.partials.logout-modal')

@auth
<div id="session-timeout-modal" data-session-lifetime="{{ config('session.lifetime', 120) }}" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0, 0, 0, 0.6); z-index: 99999; justify-content: center; align-items: center; backdrop-filter: blur(3px);">
    <div style="background: white; padding: 30px; border-radius: 12px; width: 400px; max-width: 90%; text-align: center; box-shadow: 0 10px 25px rgba(0,0,0,0.2);">
        <div style="font-size: 40px; margin-bottom: 10px;">⏰</div>
        <h2 style="font-size: 20px; font-weight: 700; color: #111827; margin-bottom: 10px;">Session Expired</h2>
        <p style="font-size: 14px; color: #6b7280; margin-bottom: 20px;">Your session has timed out due to inactivity or expiration. Please log back in to continue.</p>
        <a href="{{ route('login') }}" style="display: block; width: 100%; padding: 12px; background: #2563eb; color: white; text-decoration: none; border-radius: 6px; font-weight: 600; font-size: 14px; box-sizing: border-box;">Log Back In</a>
    </div>
</div>
@endauth

<!-- JS -->
<script nonce="{{ request()->attributes->get('csp_nonce') }}" src="{{ asset('js/templates/admin-inline-1.js') }}?v={{ filemtime(public_path('js/templates/admin-inline-1.js')) }}"></script>

@auth
<script nonce="{{ request()->attributes->get('csp_nonce') }}" src="{{ asset('js/templates/session-timeout.js') }}?v={{ filemtime(public_path('js/templates/session-timeout.js')) }}"></script>
@endauth

<script nonce="{{ request()->attributes->get('csp_nonce') }}" src="{{ asset('js/password-toggle.js') . '?v=' . filemtime(public_path('js/password-toggle.js')) }}"></script>
</body>
</html>
