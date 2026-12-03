<!DOCTYPE html>
<html lang="en">
<head>
@include('partials.security-runtime')
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Maintenance</title>
    <style nonce="{{ request()->attributes->get('csp_nonce') }}">body{margin:0;display:grid;min-height:100vh;place-items:center;background:#f1f5f9;color:#172033;font-family:Arial,sans-serif}.box{max-width:520px;padding:40px;text-align:center;background:#fff;border:1px solid #e2e8f0;border-radius:12px;box-shadow:0 12px 30px #0f172a18}h1{margin:0 0 12px;color:#173b82}p{color:#64748b;line-height:1.6}</style>
@include('partials.favicon')
</head>
<body><main class="box"><h1>System Maintenance</h1><p>The system is temporarily unavailable while maintenance is being performed. Please try again later.</p></main></body>
</html>
