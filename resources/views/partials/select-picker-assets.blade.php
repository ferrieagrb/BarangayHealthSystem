@once
    <link rel="stylesheet" href="{{ asset('css/supply-form-picker.css') }}?v={{ filemtime(public_path('css/supply-form-picker.css')) }}">
    <script nonce="{{ request()->attributes->get('csp_nonce') }}" src="{{ asset('js/supply-form-picker.js') }}?v={{ filemtime(public_path('js/supply-form-picker.js')) }}" defer></script>
@endonce
