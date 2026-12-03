<script nonce="{{ request()->attributes->get('csp_nonce') }}" src="{{ asset('js/input-autocomplete.js') }}"></script>
@once
<script nonce="{{ request()->attributes->get('csp_nonce') }}" type="application/json" data-input-capitalization>@json(config('input_capitalization'))</script>
<script nonce="{{ request()->attributes->get('csp_nonce') }}" src="{{ asset('js/input-capitalization.js') }}?v={{ filemtime(public_path('js/input-capitalization.js')) }}" defer></script>
@endonce
