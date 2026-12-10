<!DOCTYPE html>
<html lang="en">
<head>
@include('partials.security-runtime')
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Barangay Amuyong | Health & Community Portal</title>
    
    <!-- Google Fonts & FontAwesome Icons -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" integrity="sha384-iw3OoTErCYJJB9mCa8LNS2hbsQ7M3C0EpIsO/H5+EGAkPGc6rk+V8i04oW/K5xq0" crossorigin="anonymous">
    
    <link rel="stylesheet" href="{{ asset('css/citizenhome.css') }}?v={{ filemtime(public_path('css/citizenhome.css')) }}">
    @include('partials.button-action-assets')
    <link rel="stylesheet" href="{{ asset('css/public-home.css') }}?v={{ filemtime(public_path('css/public-home.css')) }}">
@include('partials.favicon')
</head>
<body class="public-home">

    @include('public.partials.header', ['activeNav' => 'home'])

    @php
        $clinicTime = now('Asia/Manila');
        $clinicOpen = $clinicTime->isWeekday() && $clinicTime->hour >= 8 && $clinicTime->hour < 17;
    @endphp

    <main class="container portal-main">
        <section class="portal-hero" aria-labelledby="portal-title">
            <div class="portal-intro">
                <span class="portal-kicker"><i class="fa-regular fa-circle-check" aria-hidden="true"></i> Public Health Portal</span>
                <h1 id="portal-title">Accessible health care for Barangay Amuyong.</h1>
                <p>Check clinic hours, community announcements, and verify your resident QR health pass in seconds.</p>
            </div>

            <div class="portal-hero-frame">
                <img src="{{ asset('images/amuyong-health-center.webp') }}" alt="" width="1280" height="720" fetchpriority="high">
            </div>

            <div class="portal-actions">
                <a class="portal-action portal-action-primary" href="{{ route('public.qr-scanner', [], false) }}">
                    <i class="fa-solid fa-qrcode" aria-hidden="true"></i> QR Scanner
                </a>
                <a class="portal-action" href="{{ route('publiccalendar') }}">
                    <i class="fa-regular fa-calendar" aria-hidden="true"></i> Calendar
                </a>
            </div>
        </section>

        <section class="portal-services" aria-label="Health services">
            <a class="portal-service" href="{{ route('contactdirectory') }}">
                <span class="portal-icon"><i class="fa-regular fa-hospital" aria-hidden="true"></i></span>
                <span class="portal-service-copy">
                    <strong>Health Center</strong>
                    <span>Mon–Fri · 8 AM–5 PM</span>
                </span>
                <span @class(['portal-status', 'is-open' => $clinicOpen]) title="Based on regular clinic hours">
                    {{ $clinicOpen ? 'Open' : 'Closed' }}
                </span>
            </a>
            <a class="portal-service" href="{{ route('public.qr-scanner', [], false) }}">
                <span class="portal-icon"><i class="fa-solid fa-qrcode" aria-hidden="true"></i></span>
                <span class="portal-service-copy">
                    <strong>QR Health Pass</strong>
                    <span>Instant check-in &amp; verification</span>
                </span>
                <i class="fa-solid fa-arrow-right portal-service-arrow" aria-hidden="true"></i>
            </a>
        </section>

        <section class="portal-events" aria-labelledby="portal-events-title">
            <div class="portal-section-header">
                <h2 id="portal-events-title">Recent Events</h2>
                <a href="{{ route('publiccalendar') }}">View Calendar <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
            </div>

            @if ($recentEvents->isEmpty())
                <div class="portal-empty">
                    <span class="portal-icon"><i class="fa-regular fa-calendar" aria-hidden="true"></i></span>
                    <p>No recent events available at the moment.</p>
                </div>
            @else
                <div class="portal-event-grid">
                    @foreach ($recentEvents as $event)
                        @php $eventDate = \Illuminate\Support\Carbon::parse($event->start); @endphp
                        <article class="portal-event">
                            <time datetime="{{ $eventDate->toDateString() }}">
                                <i class="fa-regular fa-calendar" aria-hidden="true"></i> {{ $eventDate->format('M d, Y') }}
                            </time>
                            <h3>{{ $event->title }}</h3>
                            @if ($event->description)
                                <p>{{ \Illuminate\Support\Str::limit($event->description, 120) }}</p>
                            @endif
                        </article>
                    @endforeach
                </div>
            @endif
        </section>

        <section class="portal-announcements" aria-labelledby="portal-announcements-title">
            <div class="portal-section-header">
                <h2 id="portal-announcements-title">
                    Announcements
                    @if ($recentAnnouncements->isNotEmpty())
                        <span class="portal-count">{{ $recentAnnouncements->count() }}</span>
                    @endif
                </h2>
                <a href="{{ route('public.announcements') }}" aria-label="All announcements">All <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
            </div>

            @if ($recentAnnouncements->isNotEmpty())
                @php $logoUrl = \App\Models\SystemSetting::logoUrl(); @endphp
            @endif
            <div class="portal-announcement-grid">
                @forelse($recentAnnouncements as $announcement)
                    <a href="{{ route('public.announcements.show', $announcement) }}" class="portal-announcement">
                        <img src="{{ $announcement->images->first()?->url ?? $logoUrl }}" alt="" loading="lazy" data-csp-fallback-src="{{ $logoUrl }}">
                        <div class="portal-announcement-meta">
                            <span>{{ $announcement->category ?: 'General' }}</span>
                            @if ($announcement->created_at)
                                <time datetime="{{ $announcement->created_at->toDateString() }}">{{ $announcement->created_at->format('M d, Y') }}</time>
                            @endif
                        </div>
                        <h3>{{ $announcement->title }}</h3>
                        <p>{{ \Illuminate\Support\Str::limit($announcement->description, 150) }}</p>
                    </a>
                @empty
                    <div class="portal-empty portal-empty-announcements">
                        <span class="portal-icon"><i class="fa-solid fa-bullhorn" aria-hidden="true"></i></span>
                        <p>No announcements posted right now.</p>
                    </div>
                @endforelse
            </div>
        </section>
    </main>

    @include('public.partials.footer')
</body>
</html>
