<script nonce="{{ request()->attributes->get('csp_nonce') }}" src="{{ asset('js/live-search.js') }}?v={{ filemtime(public_path('js/live-search.js')) }}" defer></script>
