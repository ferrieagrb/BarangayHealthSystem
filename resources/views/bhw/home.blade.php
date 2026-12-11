@extends('templates.layout')

@section('CSSown')
<link rel="stylesheet" href="{{ asset('css/dashboard-diagnosis.css') }}?v={{ filemtime(public_path('css/dashboard-diagnosis.css')) }}">
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha384-sHL9NAb7lN7rfvG5lfHpm643Xkcjzp4jFvuavGOndn6pjVqS6ny56CAt3nsEVT4H" crossorigin="anonymous">
<link rel="stylesheet" href="{{ asset('css/bhw/home.css') }}">
<link rel="stylesheet" href="{{ asset('css/bhw/diagnosis-heatmap.css') }}?v={{ filemtime(public_path('css/bhw/diagnosis-heatmap.css')) }}">
<style nonce="{{ request()->attributes->get('csp_nonce') }}">
    .bhw-home { padding-bottom: 28px; }
    .home-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 18px; }
    .home-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; padding: 20px; box-shadow: 0 2px 8px rgba(15, 23, 42, .05); }
    .home-card-wide { grid-column: 1 / -1; }
    .home-card-header { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; margin-bottom: 15px; }
    .home-card h2 { color: #0f172a; font-size: 18px; }
    .home-card-header p { margin-top: 4px; color: #64748b; font-size: 13px; }
    .home-card-header a { color: #2563eb; font-size: 12px; font-weight: 600; text-decoration: none; white-space: nowrap; }
    .home-list { display: grid; gap: 9px; }
    .home-list-item { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 12px; border: 1px solid #eef2f7; border-radius: 9px; }
    .home-list-item strong { display: block; color: #1e293b; font-size: 13px; }
    .home-list-item small { display: block; margin-top: 3px; color: #64748b; }
    .home-list-item time { color: #2563eb; font-size: 12px; font-weight: 600; white-space: nowrap; }
    .home-status { padding: 4px 8px; border-radius: 999px; color: #92400e; background: #fef3c7; font-size: 11px; font-weight: 700; white-space: nowrap; }
    .home-status.good { color: #166534; background: #dcfce7; }
    .home-table { width: 100%; border-collapse: collapse; font-size: 13px; }
    .home-table th, .home-table td { padding: 10px 8px; border-bottom: 1px solid #eef2f7; text-align: left; }
    .home-table th { color: #64748b; font-size: 11px; text-transform: uppercase; }
    .home-empty { padding: 18px; color: #64748b; text-align: center; }
    .home-map { height: 380px; overflow: hidden; border-radius: 10px; }
    @media (max-width: 800px) { .home-grid { grid-template-columns: 1fr; } .home-card-wide { grid-column: auto; } }
</style>
<link rel="stylesheet" href="{{ asset('css/bhw/shared-ui.css') }}">
<link rel="stylesheet" href="{{ asset('css/bhw/dashboard-mobile.css') }}?v={{ filemtime(public_path('css/bhw/dashboard-mobile.css')) }}">
@endsection

@section('content')
<div class="bhw-home">
    <div class="page-top">
        <div class="page-title-group">
            <h1>BHW Dashboard</h1>
            <p>Daily operational view for residents, health services, inventory, and follow-up work.</p>
            <p class="home-mobile-scope">{{ $dashboardDiagnosis['scope'] }}</p>
        </div>
    </div>

    <div class="summary-cards">
        <div class="summary-card"><span>Total Citizens</span><strong>{{ $totalCitizens }}</strong><div class="dashboard-card-trend trend-{{ $dashboardTrends['citizens']['state'] }}"><b>{{ $dashboardTrends['citizens']['icon'] }} {{ $dashboardTrends['citizens']['value'] }}</b><small>vs previous 14 days</small></div><small>Registered residents</small></div>
        <div class="summary-card"><span>Inventory Units</span><strong>{{ $totalInventoryUnits }}</strong><div class="dashboard-card-trend trend-{{ $dashboardTrends['inventory']['state'] }}"><b>{{ $dashboardTrends['inventory']['icon'] }} {{ $dashboardTrends['inventory']['value'] }}</b><small>vs previous 14 days</small></div><small>{{ $totalInventory }} supply records</small></div>
        <div class="summary-card"><span>Total Referrals</span><strong>{{ $totalReferrals }}</strong><div class="dashboard-card-trend trend-{{ $dashboardTrends['referrals']['state'] }}"><b>{{ $dashboardTrends['referrals']['icon'] }} {{ $dashboardTrends['referrals']['value'] }}</b><small>vs previous 14 days</small></div><small>Recorded referral forms</small></div>
        <div class="summary-card"><span>Trending Diagnosis</span><strong>{{ $popularDisease }}</strong><div class="dashboard-card-trend trend-{{ $dashboardTrends['diagnoses']['state'] }}"><b>{{ $dashboardTrends['diagnoses']['icon'] }} {{ $dashboardTrends['diagnoses']['value'] }}</b><small>vs previous 14 days</small></div><small>Most recorded diagnosis</small></div>
    </div>

    <section class="home-card home-mobile-diagnoses" aria-labelledby="home-mobile-diagnosis-title">
        <div class="home-mobile-card-heading">
            <h2 id="home-mobile-diagnosis-title">Top Recorded Diagnoses</h2>
            <span>Last 30 days</span>
        </div>
        @php
            $mobileDiagnosisLabels = array_slice($dashboardDiagnosis['rankingLabels'], 0, 3);
            $mobileDiagnosisPeak = max([1, ...$dashboardDiagnosis['rankingRecords']]);
        @endphp
        <ol class="home-mobile-ranking">
            @forelse($mobileDiagnosisLabels as $index => $label)
                @php $records = $dashboardDiagnosis['rankingRecords'][$index]; @endphp
                <li>
                    <div><span>{{ $label }}</span><strong>{{ number_format($records) }}</strong></div>
                    <span class="home-mobile-ranking-track" aria-hidden="true"><span style="width: {{ 100 * $records / $mobileDiagnosisPeak }}%"></span></span>
                </li>
            @empty
                <li class="home-empty">No diagnosis counts meet the privacy threshold.</li>
            @endforelse
        </ol>
    </section>

    <details class="home-card home-visual home-map-panel" open>
        <summary><strong>Barangay Coverage Map</strong><small>Amuyong, Alfonso</small></summary>
        <div class="home-card-header"><div><h2>Geospatial Diagnosis Heatmap</h2><p>Diagnosis hotspots in the last 7 days, by Purok and subgroup.</p></div><a href="{{ route('healthrecord') }}">Open health records</a></div>
        <div id="bhwCitizenHeatmap" class="home-map" role="region" aria-label="Diagnosis concentration heatmap" aria-describedby="bhwHeatmapStatus"></div>
        <details class="home-map-options" open>
            <summary>Map controls</summary>
            <div id="bhwHeatmapMapTools" class="home-map-tools" hidden>
                <select aria-label="Map view">
                    <option value="satellite">Satellite</option>
                    <option value="street">Street map</option>
                </select>
                <button type="button">Balik sa Amuyong</button>
            </div>
            @include('bhw.partials.heatmap-controls', ['prefix' => 'bhwHeatmap'])
        </details>
    </details>

    <details class="home-visual home-diagnosis-panel">
        <summary><strong>Diagnosis charts</strong><small>Top diagnoses, monthly activity and forecast</small></summary>
        @include('partials.dashboard-diagnosis')
    </details>

    <div class="home-grid">
        <section class="home-card">
            <div class="home-card-header"><div><h2>Upcoming Events</h2><p>{{ $upcomingEventsCount }} scheduled activities</p></div><a href="{{ url('/calendar') }}">Open calendar</a></div>
            <div class="home-list">
                @forelse($upcomingEvents as $event)
                    <div class="home-list-item"><div><strong>{{ $event->title }}</strong><small>{{ $event->description ?? 'Barangay health activity' }}</small></div><time>{{ \Carbon\Carbon::parse($event->start)->format('M d, Y') }}</time></div>
                @empty <div class="home-empty">No upcoming events.</div> @endforelse
            </div>
        </section>

        <section class="home-card">
            <div class="home-card-header"><div><h2>Inventory Watch</h2><p>Supplies at or below minimum stock</p></div><a href="{{ route('supplies.index') }}">Manage stock</a></div>
            <div class="home-list">
                @forelse($lowStockSupplies as $supply)
                    <div class="home-list-item">
                        <div><strong>{{ $supply->display_name }}</strong><small>Remaining: {{ $supply->quantity }} / Minimum: {{ $supply->min_stock }}</small></div>
                        <span class="home-status">{{ $supply->quantity <= 0 ? 'Out of stock' : 'Low stock' }}</span>
                    </div>
                @empty <div class="home-empty">Inventory levels are currently stable.</div> @endforelse
            </div>
        </section>

        <section class="home-card home-card-wide home-referrals">
            <div class="home-card-header"><div><h2>Recent Referrals</h2><p>Referral forms prepared at the health center</p></div><a href="{{ route('referrals.index') }}">View referrals</a></div>
            <table class="home-table" role="table" aria-label="Recent referrals"><thead role="rowgroup"><tr role="row"><th scope="col">Date</th><th scope="col">Patient</th><th scope="col">Generated By</th></tr></thead><tbody role="rowgroup">
                @forelse($recentReferrals as $referral)
                    <tr role="row"><td role="cell" class="home-referral-date" data-label="Date">{{ \Carbon\Carbon::parse($referral->date_of_referral)->format('M d, Y') }}</td><td role="cell" class="home-referral-patient" data-label="Patient">{{ $referral->name }}</td><td role="cell" class="home-referral-author" data-label="Generated By">{{ $referral->user->name ?? 'Legacy / System' }}</td></tr>
                @empty <tr role="row"><td role="cell" colspan="3" class="home-empty">No referrals recorded.</td></tr> @endforelse
            </tbody></table>
        </section>

        <section class="home-card home-card-wide">
            <div class="home-card-header"><div><h2>Announcements</h2><p>Latest community notices</p></div><a href="{{ route('announcements') }}">View all</a></div>
            <div class="home-list">
                @forelse($recentAnnouncements as $announcement)
                    <div class="home-list-item"><div><strong>{{ $announcement->title }}</strong><small>{{ $announcement->category ?? 'General notice' }}</small></div><time>{{ $announcement->created_at->format('M d') }}</time></div>
                @empty <div class="home-empty">No recent announcements.</div> @endforelse
            </div>
        </section>
    </div>
</div>
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
    (() => {
        const mobile = window.matchMedia('(max-width: 768px)');
        const dashboard = document.querySelector('.bhw-home');
        const map = dashboard.querySelector('.home-map-panel');
        const mapHeading = map.querySelector('.home-card-header');
        const mapCanvas = map.querySelector('.home-map');
        const mapOptions = dashboard.querySelector('.home-map-options');
        const diagnosisDetails = dashboard.querySelector('.home-diagnosis-panel');
        const referrals = dashboard.querySelector('.home-referrals');
        const referralSlot = document.createComment('Desktop referrals position');
        referrals.before(referralSlot);
        const update = () => {
            (mobile.matches ? map : referralSlot).after(referrals);
            if (mobile.matches) mapCanvas.after(mapHeading);
            else mapCanvas.before(mapHeading);
            map.open = true;
            mapOptions.open = !mobile.matches;
            diagnosisDetails.open = !mobile.matches;
        };
        update();
        mobile.addEventListener('change', update);
    })();
</script>
@endsection

@section('scripts')
<script nonce="{{ request()->attributes->get('csp_nonce') }}" src="{{ asset('vendor/apexcharts.min.js') }}" integrity="sha384-cJlvWpbmoXz6e0KOjuGvRvPAmpbT2/pv/487Wnp9XYCilJSYY343+MEW4+Ivil2k" crossorigin="anonymous"></script>
<script nonce="{{ request()->attributes->get('csp_nonce') }}" id="bhwHeatmapData" type="application/json">@json($purokHeatmapData)</script>
<script nonce="{{ request()->attributes->get('csp_nonce') }}" src="{{ asset('js/bhw/diagnosis-heatmap.js') }}?v={{ filemtime(public_path('js/bhw/diagnosis-heatmap.js')) }}"></script>
<script nonce="{{ request()->attributes->get('csp_nonce') }}" src="{{ asset('vendor/leaflet.js') }}" integrity="sha384-cxOPjt7s7Iz04uaHJceBmS+qpjv2JkIHNVcuOrM+YHwZOmJGBXI00mdUXEq65HTH" crossorigin="anonymous"></script>
<script nonce="{{ request()->attributes->get('csp_nonce') }}" src="{{ asset('js/bhw/analytics-heatmap.js') }}?v={{ filemtime(public_path('js/bhw/analytics-heatmap.js')) }}"></script>
<script nonce="{{ request()->attributes->get('csp_nonce') }}" src="{{ asset('js/bhw/home-heatmap.js') }}?v={{ filemtime(public_path('js/bhw/home-heatmap.js')) }}"></script>
<script nonce="{{ request()->attributes->get('csp_nonce') }}">initBhwHomeMap();</script>
@endsection
