@php use Williamug\Audited\Support\UiScript; @endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Audit log — {{ config('app.name') }}</title>
    <script{!! UiScript::nonce() !!}>
        // Use the theme the visitor already picked in the application. These are the
        // keys used by Laravel's starter kits, Flux and Filament.
        (() => {
            const root = document.documentElement
            const system = matchMedia('(prefers-color-scheme: dark)')
            const saved = ['appearance', 'flux.appearance', 'theme'].map((key) => localStorage.getItem(key)).find(Boolean)
            const apply = () => {
                const dark = saved === 'dark' || (saved !== 'light' && system.matches)
                root.classList.toggle('dark', dark)
                root.dataset.bsTheme = root.style.colorScheme = dark ? 'dark' : 'light'
            }
            apply()
            system.addEventListener('change', apply)
        })()
    </script>
    <style{!! UiScript::nonce() !!}>
        :root { color-scheme: light dark; }
        :where(body) { font-family: system-ui, sans-serif; }
        .audited-page { margin: 0 auto; max-width: 1200px; padding: 24px 16px; }
        .audited-page header { display: flex; flex-wrap: wrap; gap: 8px 16px; align-items: baseline; justify-content: space-between; margin-bottom: 20px; }
        .audited-page h1 { font-size: 22px; font-weight: 600; margin: 0; }
        .audited-page a { color: inherit; font-size: 14px; }
    </style>
    {!! UiScript::applicationStyles() !!}
    @auditedScripts
</head>
<body>
    <div class="audited-page">
        <header>
            <h1>Audit log</h1>
            <a href="{{ url('/') }}">Back to {{ config('app.name') }}</a>
        </header>
        <audited-log-table></audited-log-table>
        <noscript>The audit log needs JavaScript.</noscript>
    </div>
</body>
</html>
