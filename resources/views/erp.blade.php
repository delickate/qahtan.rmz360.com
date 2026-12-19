<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="qj-base" content="{{ url('/') }}">
    <meta http-equiv="Content-Security-Policy" content="default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline'; script-src 'self'; connect-src 'self'; frame-src 'self' blob: about:">
    <title>{{ config('app.name', 'Qahtan Jewellery ERP') }}</title>
    <link rel="stylesheet" href="{{ asset('erp/css/app.css') }}?v={{ filemtime(public_path('erp/css/app.css')) }}">
    <link rel="stylesheet" href="{{ asset('erp/web/web.css') }}?v={{ filemtime(public_path('erp/web/web.css')) }}">
    <link rel="stylesheet" href="{{ asset('erp/css/office2010.css') }}?v={{ filemtime(public_path('erp/css/office2010.css')) }}">
    <link rel="stylesheet" href="{{ asset('erp/css/corporate.css') }}?v={{ filemtime(public_path('erp/css/corporate.css')) }}">
</head>
<body>
    <div id="root"></div>
    <div id="modals"></div>
    <div id="toasts"></div>
    <noscript>JavaScript is required for the ERP.</noscript>
    @php($v = max(array_map('filemtime', array_merge(glob(public_path('erp/js/*.js')), glob(public_path('erp/js/screens/*.js'))))))
    <script src="{{ asset('erp/web/web-shim.js') }}?v={{ filemtime(public_path('erp/web/web-shim.js')) }}"></script>
    <script src="{{ asset('erp/js/tax-engine.js') }}?v={{ $v }}"></script>
    <script src="{{ asset('erp/vendor/JsBarcode.all.min.js') }}"></script>
    @foreach (['core', 'icons', 'icons-line', 'print', 'shell', 'nav', 'screens/dashboard', 'screens/crud', 'screens/masters', 'screens/products', 'screens/voucher', 'screens/pos', 'screens/manufacturing', 'screens/reports', 'screens/admin', 'boot'] as $s)
        <script src="{{ asset('erp/js/' . $s . '.js') }}?v={{ $v }}"></script>
    @endforeach
</body>
</html>
