<link rel="stylesheet" href="{{ asset('css/action-controls.css') }}?v={{ filemtime(public_path('css/action-controls.css')) }}">
<script nonce="{{ request()->attributes->get('csp_nonce') }}" src="{{ asset('js/button-actions.js') }}?v={{ is_file(public_path('js/button-actions.js')) ? filemtime(public_path('js/button-actions.js')) : '1' }}" defer></script>
