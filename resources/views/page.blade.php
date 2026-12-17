<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Audit log — {{ config('app.name') }}</title>
    <style>
        :root { color-scheme: light dark; }
        body { margin: 0 auto; max-width: 1200px; padding: 24px 16px; font-family: system-ui, sans-serif; }
        header { display: flex; flex-wrap: wrap; gap: 8px 16px; align-items: baseline; justify-content: space-between; margin-bottom: 20px; }
        h1 { font-size: 22px; margin: 0; }
        a { color: inherit; font-size: 14px; }
    </style>
    @auditedScripts
</head>
<body>
    <header>
        <h1>Audit log</h1>
        <a href="{{ url('/') }}">Back to {{ config('app.name') }}</a>
    </header>
    <audited-log-table></audited-log-table>
    <noscript>The audit log needs JavaScript.</noscript>
</body>
</html>
