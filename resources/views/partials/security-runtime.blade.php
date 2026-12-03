@once
<meta name="csp-nonce" content="{{ request()->attributes->get('csp_nonce') }}">
<script nonce="{{ request()->attributes->get('csp_nonce') }}" src="{{ asset('js/security-runtime.js') }}?v={{ filemtime(public_path('js/security-runtime.js')) }}"></script>
@endonce
