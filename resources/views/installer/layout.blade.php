<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ qalam_dir() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('installer.title') }} — Qalam</title>
    <link rel="icon" href="{{ asset('brand/favicon.svg') }}" type="image/svg+xml">
    <style>
        :root{--bg:#f6f5f2;--card:#fff;--ink:#1d1d1f;--muted:#6b6b73;--line:#e6e4df;--brand:#0F5C57;--accent:#E3A23B;--ok:#15803d;--bad:#b91c1c}
        *{box-sizing:border-box}
        body{margin:0;background:var(--bg);color:var(--ink);font-family:"IBM Plex Sans Arabic","Segoe UI",Tahoma,system-ui,sans-serif;line-height:1.7}
        .wrap{max-width:720px;margin:48px auto;padding:0 20px}
        .head{display:flex;align-items:center;justify-content:space-between;margin-bottom:24px}
        .brand{display:flex;align-items:center;gap:10px;font-weight:700;font-size:22px;color:var(--brand)}
        .brand small{font-weight:400;color:var(--muted);font-size:14px}
        .langs a{color:var(--muted);text-decoration:none;margin-inline-start:12px;font-size:14px}
        .langs a.on{color:var(--brand);font-weight:600}
        .steps{display:flex;gap:6px;margin-bottom:20px}
        .steps span{flex:1;height:4px;border-radius:4px;background:var(--line)}
        .steps span.done{background:var(--brand)}
        .card{background:var(--card);border:1px solid var(--line);border-radius:14px;padding:28px}
        h1{font-size:22px;margin:0 0 6px}
        p.lead{color:var(--muted);margin:0 0 20px}
        label{display:block;font-weight:600;font-size:14px;margin:14px 0 6px}
        input,select{width:100%;padding:10px 12px;border:1px solid var(--line);border-radius:10px;font:inherit;background:#fff}
        input:focus,select:focus{outline:2px solid var(--brand);outline-offset:1px}
        .ltr{direction:ltr;text-align:left}
        .row{display:grid;grid-template-columns:2fr 1fr;gap:12px}
        .btn{display:inline-block;background:var(--brand);color:#fff;border:0;border-radius:10px;padding:11px 22px;font:inherit;font-weight:600;cursor:pointer;text-decoration:none}
        .btn[disabled]{opacity:.4;cursor:not-allowed}
        .btn.ghost{background:transparent;color:var(--brand);border:1px solid var(--line)}
        .actions{display:flex;justify-content:space-between;align-items:center;margin-top:24px;gap:12px}
        .errors{background:#fef2f2;border:1px solid #fecaca;color:var(--bad);border-radius:10px;padding:12px 14px;margin-bottom:16px;font-size:14px;word-break:break-word}
        .note{background:#f0f7f7;border:1px solid #d5e8e8;border-radius:10px;padding:12px 14px;font-size:14px;color:var(--brand)}
        table{width:100%;border-collapse:collapse;font-size:14px}
        td,th{padding:8px 4px;border-bottom:1px solid var(--line);text-align:start}
        th{color:var(--muted);font-weight:600;padding-top:18px}
        .ok{color:var(--ok);font-weight:700}
        .bad{color:var(--bad);font-weight:700}
        .hint{color:var(--muted);font-size:13px;margin-top:4px}
        .foot{text-align:center;color:var(--muted);font-size:12px;margin-top:24px}
        .foot a{color:inherit}
    </style>
</head>
<body>
<div class="wrap">
    <div class="head">
        <div class="brand"><img src="{{ asset('brand/qalam-mark.svg') }}" alt="" width="30" height="39"> قلم <small>Qalam</small></div>
        <div class="langs">
            @foreach (config('qalam.locales') as $code => $locale)
                <a href="?lang={{ $code }}" class="{{ app()->getLocale() === $code ? 'on' : '' }}">{{ $locale['name'] }}</a>
            @endforeach
        </div>
    </div>

    <div class="steps">
        @for ($i = 1; $i <= 4; $i++)
            <span class="{{ $step >= $i ? 'done' : '' }}"></span>
        @endfor
    </div>

    <div class="card">
        @if ($errors->any())
            <div class="errors">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        @yield('content')
    </div>

    <div class="foot">{{ __('installer.footer') }} — <a href="https://j-a.sa" target="_blank" rel="noopener">j-a.sa</a></div>
</div>
</body>
</html>
