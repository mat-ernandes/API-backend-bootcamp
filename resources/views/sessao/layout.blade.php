<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title') · Consultório</title>
    <style>
        body { font-family: system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif; color: #1f2937; background: #f3f4f6; margin: 0; line-height: 1.5; }
        main { max-width: 480px; margin: 48px auto; padding: 24px; background: #ffffff; border-radius: 8px; }
        h1 { font-size: 1.5rem; margin-top: 0; }
        .quando { font-size: 1.25rem; font-weight: bold; }
        form { margin: 12px 0; }
        button { width: 100%; font-size: 1rem; padding: 14px; border: 2px solid transparent; border-radius: 6px; cursor: pointer; color: #ffffff; }
        button:focus-visible { outline: 3px solid #111827; outline-offset: 2px; }
        .confirmar { background: #15803d; }
        .cancelar { background: #b91c1c; }
        .remarcar { background: #1d4ed8; }
        .aviso { font-size: 0.9rem; color: #4b5563; }
    </style>
</head>
<body>
    <main>
        @yield('content')
    </main>
</body>
</html>
