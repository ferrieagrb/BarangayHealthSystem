
@extends('templates.superadmin')
@section('title', 'Dashboard')

@section('CSSown')
<link rel="stylesheet" href="{{ asset('css/superadmin/superadmin_dashboard.css') }}?v={{ filemtime(public_path('css/superadmin/superadmin_dashboard.css')) }}">
@endsection

@section('content')
<div class="dashboard-container">

    {{-- Dashboard Header --}}
    <div class="page-top">
        <div class="page-title-group">
            <h1>Superadmin Dashboard</h1>
            <p>System-wide security, user, and performance overview.</p>
        </div>
        <button type="button" class="sa-refresh" id="refreshDashboard">Refresh dashboard</button>
    </div>

    <section class="sa-stat-grid" aria-label="System overview">
        @foreach([
            ['label' => 'Registered users', 'value' => $totalUsers ?? 0, 'icon' => 'bx-group'],
            ['label' => 'Users online', 'value' => $activeUserCount ?? 0, 'icon' => 'bx-user-check'],
            ['label' => 'Failed logins · 24h', 'value' => $failedLoginCount ?? 0, 'icon' => 'bx-shield-x'],
            ['label' => 'Locked accounts', 'value' => $lockedAccountCount ?? 0, 'icon' => 'bx-lock-alt'],
        ] as $stat)
            <article class="sa-stat"><span class="sa-stat-icon"><i class="bx {{ $stat['icon'] }}" aria-hidden="true"></i></span><div><p>{{ $stat['label'] }}</p><strong @if($stat['icon'] === 'bx-user-check') id="onlineUserCount" @endif>{{ number_format($stat['value']) }}</strong></div></article>
        @endforeach
    </section>

    {{-- Analytics Charts --}}
    <div class="dashboard-grid-2">

        <div class="dashboard-card">
            <h2 class="dashboard-card-title">User Growth Analytics</h2>
            <p class="dashboard-card-subtitle">Daily User Registrations</p>

            <div class="chart-container">
                <div id="userAnalyticsApexChart"><p class="sa-message">Loading user registrations...</p></div>
            </div>
        </div>

        <div class="dashboard-card">
            <h2 class="dashboard-card-title">Website Traffic &amp; Performance</h2>
            <p class="dashboard-card-subtitle">Daily Page Views / Activity</p>

            <div class="chart-container">
                <div id="websitePerformanceChart"><p class="sa-message">Loading website activity...</p></div>
            </div>
        </div>

    </div>

    {{-- Security and Access Control --}}
    <div class="dashboard-stack">

        <div class="dashboard-header-flex">
            <h2>Security &amp; Access Control Monitor</h2>
            <span class="sa-subtle-label">Authentication activity · Last 24 hours</span>
        </div>

        <div class="dashboard-grid-2">

            {{-- Active Sessions --}}
            <div class="dashboard-card dashboard-card-flex">
                <div>
                    <div class="dashboard-header-flex dashboard-widget-header">
                        <h3 class="dashboard-widget-title">Active Sessions</h3>

                        <span id="active-session-count-badge" class="badge-online">
                            {{ $activeUserCount ?? 0 }} Online Now
                        </span>
                    </div>

                    <div class="table-responsive">
                        <table class="dashboard-table">
                            <thead>
                                <tr>
                                    <th>User</th>
                                    <th>Login Location</th>
                                    <th>Last Active</th>
                                </tr>
                            </thead>

                            <tbody id="active-sessions-table-body">
                                @forelse($activeSessions ?? [] as $session)
                                    <tr>
                                        <td>
                                            <div class="table-user-name">
                                                {{ $session->name }}
                                            </div>
                                            <div class="table-user-email">
                                                {{ $session->email }}
                                            </div>
                                        </td>

                                        <td class="table-subtext">
                                            {{ $session->location ?? 'Location unavailable' }}
                                        </td>

                                        <td class="table-subtext">
                                            {{ \Carbon\Carbon::createFromTimestamp($session->last_activity)->diffForHumans() }}
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="3" class="empty-table">
                                            No active sessions found.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <p id="sessionsStatus" class="sa-status-note" role="status">Active in the last 15 minutes. Refreshes every 10 seconds.</p>
                </div>
            </div>

            {{-- Security Alerts --}}
            <div class="dashboard-card dashboard-card-flex">
                <div>
                    <div class="dashboard-header-flex dashboard-widget-header">
                        <h3 class="dashboard-widget-title">Security Alerts</h3>
                        <span class="sa-subtle-label">Account security</span>
                    </div>

                    <div class="security-alert-box">
                        <div class="security-alert-title">
                            {{ ($failedLoginCount ?? 0) > 0 ? 'Failed sign-in attempts recorded' : 'No failed sign-ins recorded' }}
                        </div>

                        <div class="security-alert-desc">
                            Recorded
                            <strong>{{ $failedLoginCount ?? 0 }}</strong>
                            failed authentication attempts within the tracking
                            period. <strong>{{ $lockedAccountCount ?? 0 }}</strong> accounts currently locked.
                        </div>
                    </div>
                </div>

                <div class="security-button-wrapper">
                    <a href="{{ route('superadmin.audit-logs', ['source' => 'authentication', 'category' => 'failed_logins']) }}" class="sa-inline-link">Review authentication logs <span aria-hidden="true">&rarr;</span></a>
                </div>
            </div>

        </div>

        {{-- System Audit Trail --}}
        <div class="dashboard-card">
            <h3 class="dashboard-widget-title audit-trail-title">
                System Audit Trail
            </h3>

            <div class="table-responsive">
                <table class="dashboard-table audit-table">
                    <thead>
                        <tr>
                            <th>Admin / User</th>
                            <th>Action</th>
                            <th>Description</th>
                            <th>IP Address</th>
                            <th>Timestamp</th>
                        </tr>
                    </thead>

                    <tbody>
                        @forelse($auditLogs ?? [] as $log)
                            <tr>
                                <td class="table-user-name">
                                    {{ $log->admin_name ?? 'System' }}
                                </td>

                                <td>
                                    <span class="badge-action">
                                        {{ $log->action }}
                                    </span>
                                </td>

                                <td>{{ $log->description }}</td>

                                <td class="table-mono">
                                    {{ $log->ip_address ?? 'N/A' }}
                                </td>

                                <td class="table-subtext">
                                    {{ \Carbon\Carbon::parse($log->created_at)->format('M d, Y h:i A') }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="empty-table">
                                    No audit logs recorded yet.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

    </div>
</div>

<script nonce="{{ request()->attributes->get('csp_nonce') }}" src="{{ asset('vendor/apexcharts.min.js') }}" integrity="sha384-cJlvWpbmoXz6e0KOjuGvRvPAmpbT2/pv/487Wnp9XYCilJSYY343+MEW4+Ivil2k" crossorigin="anonymous" defer></script>

<script nonce="{{ request()->attributes->get('csp_nonce') }}" src="{{ asset('js/superadmin/dashboard-inline-1.js') }}?v={{ filemtime(public_path('js/superadmin/dashboard-inline-1.js')) }}"></script>
@endsection
