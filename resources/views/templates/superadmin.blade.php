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
    <title>@yield('title', 'Super Admin') | BHEAMS</title>

    <link rel="stylesheet" href="{{ asset('css/layout.css') }}?v={{ filemtime(public_path('css/layout.css')) }}">
    <script nonce="{{ request()->attributes->get('csp_nonce') }}" src="{{ asset('js/ui-motion.js') }}" defer></script>
    <script nonce="{{ request()->attributes->get('csp_nonce') }}" src="{{ asset('js/superadmin/request.js') }}?v={{ filemtime(public_path('js/superadmin/request.js')) }}" defer></script>
    <link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" integrity="sha384-42kyIPf7HDYLkGffmxDhSx/3Z/53wGBs3nD6wEFxsbeDc7rMO6mkYbkAcpRsnMU2" crossorigin="anonymous" rel='stylesheet'>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    @include('partials.favicon')
    @include('partials.pwa-meta')
    <style nonce="{{ request()->attributes->get('csp_nonce') }}">
        .main-content .page-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }
        .main-content .page-title-group h1 {
            margin: 0;
            color: #0f172a;
            font-size: 30px;
            font-weight: 500;
            line-height: 1.35;
        }
        .main-content .page-title-group p {
            margin: 6px 0 0;
            color: #64748b;
            font-size: 14px;
        }
    </style>
    @yield('CSSown')
    <link rel="stylesheet" href="{{ asset('css/admin/responsive.css') }}">
    @include('partials.appearance-assets')
    <link rel="stylesheet" href="{{ asset('css/typography.css') }}?v={{ filemtime(public_path('css/typography.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/sidebar-scroll.css') }}?v={{ filemtime(public_path('css/sidebar-scroll.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/superadmin/shared-ui.css') }}?v={{ filemtime(public_path('css/superadmin/shared-ui.css')) }}">
    @include('partials.mobile-layout-assets')
</head>



<body data-appearance-role="{{ auth()->user()->role }}" class="theme-{{ $currentTheme }} font-{{ $currentFontSize }}">
@include('partials.global-loader')
@yield('scripts')
<div class="dashboard">

    <!-- SIDEBAR -->
    <div class="sidebar" id="adminSidebar" role="navigation" aria-label="Primary navigation">

        <div class="top sidebar-header">
            <a class="sidebar-brand" href="{{ auth()->user()->isSuperAdmin() ? route('superadmin.dashboard') : route('admin.home') }}" aria-label="BHEAMS home">
                <img src="{{ \App\Models\SystemSetting::logoUrl() }}" alt="Barangay Amuyong logo">
                <span>BHEAMS</span>
            </a>
            <button type="button" class="topbutton sidebar-toggle" aria-label="Collapse sidebar" aria-controls="adminSidebar" aria-expanded="true">
                <i class="bx bx-chevron-left" aria-hidden="true"></i>
            </button>
        </div>

        <div class="sidebar-nav" tabindex="0" aria-label="Navigation links">
        <ul>
            <li>
                <a href="{{ auth()->user()->isSuperAdmin() ? route('superadmin.dashboard') : route('admin.home') }}" aria-label="Dashboard" @if(request()->routeIs('superadmin.dashboard')) aria-current="page" @endif>
                    <i class="bx bx-home"></i>
                    <span class="nav-item">Home</span>
                </a>
            </li>

            <li class="{{ request()->routeIs('superadmin.users') || request()->routeIs('admin.users') ? 'active' : '' }}">
                <a href="{{ auth()->user()->isSuperAdmin() ? route('superadmin.users') : route('admin.users') }}" aria-label="User Management" @if(request()->routeIs('superadmin.users*')) aria-current="page" @endif>
                    <i class="bx bx-user"></i>
                    <span class="nav-item">Users</span>
                </a>
            </li>

            <li>
                <a href="{{ route('superadmin.system.analytics.page') }}" aria-label="System Analytics" @if(request()->routeIs('superadmin.system.analytics.page')) aria-current="page" @endif>
                    <i class="bx bx-network-chart"></i>
                    <span class="nav-item">System Analytics</span>
                </a>
            </li>

            <li>
                <a href="{{ route('superadmin.system.connections.page') }}" aria-label="System Connections" @if(request()->routeIs('superadmin.system.connections.page')) aria-current="page" @endif>
                    <i class="bx bx-link-alt"></i>
                    <span class="nav-item">Connections</span>
                </a>
            </li>

            <li>
                <a href="{{ route('superadmin.audit-logs') }}" aria-label="System Logs" @if(request()->routeIs('superadmin.audit-logs')) aria-current="page" @endif>
                    <i class="bx bx-folder"></i>
                    <span class="nav-item">System Logs</span>
                </a>
            </li>

            <li>
                <a href="{{ route('superadmin.system.settings') }}" aria-label="System Settings" @if(request()->routeIs('superadmin.system.settings*')) aria-current="page" @endif>
                    <i class="bx bx-cog"></i>
                    <span class="nav-item">System Settings</span>
                </a>
            </li>

        </ul>
        </div>

        <div class="sidebar-bottom" style="margin-top: auto; border-top: 1px solid rgba(255,255,255,0.1);">
            <ul style="list-style: none; padding: 0; margin: 0;">
                <li>
                    <a href="{{ route('settings') }}" aria-label="Account Settings" @if(request()->routeIs('settings')) aria-current="page" @endif>
                        <i class="bx bx-cog"></i>
                        <span class="nav-item">Account Settings</span>
                    </a>
                </li>
            </ul>
            @include('templates.partials.sidebar-account')
        </div>

    </div>

    <!-- MAIN -->
    <div class="main-content">
        <header class="sa-topbar">
            @include('templates.partials.mobile-menu-button')
            @include('templates.partials.mobile-account-brand', [
                'homeUrl' => auth()->user()->isSuperAdmin() ? route('superadmin.dashboard') : route('admin.home'),
                'roleLabel' => auth()->user()->isSuperAdmin() ? 'Super Admin' : 'Admin',
            ])
            <div class="sa-context"><i class="bx bx-shield-quarter" aria-hidden="true"></i><span>Administration workspace</span></div>
            <div class="sa-account">
                <span class="sa-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
                <div><strong>{{ auth()->user()->name }}</strong><small>Super Administrator</small></div>
            </div>
        </header>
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
