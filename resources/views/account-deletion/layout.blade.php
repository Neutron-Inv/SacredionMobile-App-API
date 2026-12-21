<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <meta name="color-scheme" content="light">
    <title>@yield('title') · Sacredion</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        html { -webkit-text-size-adjust: 100%; }
        body {
            margin: 0;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            font-size: 16px;
            line-height: 1.5;
            color: #111827;
            background: #f3f4f6;
        }
        main {
            max-width: 480px;
            margin: 0 auto;
            padding: max(20px, env(safe-area-inset-top)) 16px max(32px, env(safe-area-inset-bottom));
        }
        .card { background: #fff; border-radius: 14px; padding: 24px 20px; box-shadow: 0 1px 3px rgba(0, 0, 0, .08); }
        .brand { text-align: center; font-weight: 700; letter-spacing: .02em; color: #374151; margin: 4px 0 16px; }
        h1 { font-size: 22px; line-height: 1.3; margin: 0 0 8px; }
        h2 { font-size: 17px; margin: 24px 0 8px; }
        p { margin: 0 0 12px; color: #374151; }
        ul { margin: 0; padding-left: 20px; }
        li { margin: 4px 0; }
        .muted { color: #6b7280; font-size: 14px; }
        .box { border-radius: 10px; padding: 14px 16px; margin: 16px 0; font-size: 15px; }
        .box p:last-child { margin-bottom: 0; }
        .box-danger { background: #fef2f2; border: 1px solid #fecaca; color: #7f1d1d; }
        .box-danger p, .box-danger li { color: #7f1d1d; }
        .box-info { background: #f9fafb; border: 1px solid #e5e7eb; }
        .alert { border-radius: 10px; padding: 12px 14px; margin: 16px 0; font-size: 15px; }
        .alert-error { background: #fef2f2; border: 1px solid #fca5a5; color: #991b1b; }
        .alert-success { background: #f0fdf4; border: 1px solid #86efac; color: #166534; }
        .btn {
            display: flex; align-items: center; justify-content: center; gap: 10px;
            width: 100%; min-height: 48px; padding: 12px 16px; margin: 10px 0 0;
            border-radius: 10px; border: 1px solid transparent;
            font: inherit; font-weight: 600; text-decoration: none; cursor: pointer;
            -webkit-appearance: none; appearance: none;
        }
        .btn svg { flex-shrink: 0; }
        .btn-google { background: #fff; color: #1f1f1f; border-color: #747775; }
        .btn-apple { background: #000; color: #fff; }
        .btn-primary { background: #111827; color: #fff; }
        .btn-danger { background: #dc2626; color: #fff; }
        .btn-danger:disabled { background: #fca5a5; cursor: not-allowed; }
        .btn-secondary { background: #fff; color: #111827; border-color: #d1d5db; }
        .divider { display: flex; align-items: center; gap: 12px; margin: 24px 0 8px; color: #6b7280; font-size: 14px; }
        .divider::before, .divider::after { content: ""; flex: 1; height: 1px; background: #e5e7eb; }
        label { display: block; font-weight: 600; font-size: 15px; margin: 14px 0 6px; }
        input[type=email], input[type=password], input[type=text], textarea {
            width: 100%; padding: 12px; font: inherit; font-size: 16px;
            border: 1px solid #d1d5db; border-radius: 10px; background: #fff; color: #111827;
        }
        input:focus, textarea:focus { outline: 2px solid #2563eb; outline-offset: 1px; border-color: #2563eb; }
        .field-error { color: #b91c1c; font-size: 14px; margin-top: 6px; }
        .check { display: flex; gap: 10px; align-items: flex-start; font-weight: 500; margin-top: 18px; }
        .check input { width: 22px; height: 22px; margin: 1px 0 0; flex-shrink: 0; accent-color: #dc2626; }
        .center { text-align: center; }
        .icon-circle { width: 56px; height: 56px; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 4px auto 16px; }
    </style>
</head>
<body>
    <main>
        <div class="brand">SACREDION</div>
        <div class="card">
            @yield('content')
        </div>
    </main>
</body>
</html>
