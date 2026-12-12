<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Qahtan Jewellery ERP - setup required</title>
    <style>
        body { font-family: "Segoe UI", Arial, sans-serif; background: #eef2f7; color: #1d2635; display: flex; align-items: center; justify-content: center; min-height: 100vh; margin: 0; }
        .card { background: #fff; padding: 32px 36px; border-radius: 12px; max-width: 620px; box-shadow: 0 4px 14px rgba(16,30,54,.08); }
        h1 { color: #13233f; font-size: 22px; margin-top: 0; } code { background: #f1f4f9; padding: 2px 6px; border-radius: 4px; }
        .err { background: #fbe9e7; color: #8e2b20; padding: 10px; border-radius: 6px; font-size: 13px; }
    </style>
</head>
<body>
<div class="card">
    <h1>Qahtan Jewellery ERP - database setup required</h1>
    <p>The ERP tables were not found in database <code>{{ config('database.connections.mysql.database') }}</code>.</p>
    @if ($error)<p class="err">{{ $error }}</p>@endif
    <p>Run this once on the server, then reload the page:</p>
    <p><code>php artisan qj:install</code></p>
    <p>If the desktop application already uses this database, the tables are shared and this step is not needed - check the connection settings in <code>.env</code>.</p>
</div>
</body>
</html>
