@php
    $accountName = auth()->user()->name;
    $nameParts = preg_split('/\s+/u', trim($accountName), -1, PREG_SPLIT_NO_EMPTY);
    $initials = mb_strtoupper(implode('', array_map(fn ($part) => mb_substr($part, 0, 1), array_slice($nameParts, 0, 2))));
@endphp
<a class="mobile-header-brand" href="{{ $homeUrl }}" aria-label="Amuyong dashboard" hidden>
    @if($roleLabel === 'BHW')
        <span class="mobile-header-wordmark">Barangay Amuyong<br>BHEAMS</span>
    @else
        <img src="{{ asset('images/barangay-amuyong.png') }}" alt="" width="32" height="32">
        <span>Amuyong</span>
    @endif
</a>
<div class="mobile-header-account" hidden>
    <span class="mobile-header-avatar" aria-hidden="true">{{ $initials }}</span>
    <div class="mobile-header-account-label">
        <span class="mobile-header-name">{{ $accountName }}</span>
        <span class="mobile-header-role">{{ $roleLabel }}</span>
    </div>
</div>
