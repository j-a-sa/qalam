<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $dir }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title }} — {{ $site }}</title>
    <style>
        {!! $fontFace !!}
        :root{@foreach ($colors as $key => $value)--q-{{ $key }}:{{ $value }};@endforeach --q-maintenance-bg:{{ $background }}}
        *{box-sizing:border-box}
        html,body{height:100%}
        body{margin:0;min-height:100vh;display:grid;place-items:center;background:var(--q-maintenance-bg);color:#fff;font-family:{!! $fontFamily ? '"'.e($fontFamily).'",' : '' !!}"Segoe UI",Tahoma,"Noto Sans Arabic",system-ui,sans-serif;text-align:center;padding:2rem 1rem}
        main{max-width:640px;width:100%}
        .logo{max-height:64px;max-width:220px;margin:0 auto 1.5rem;display:block}
        .site{opacity:.8;letter-spacing:.02em;margin-bottom:1.5rem;font-weight:700}
        .badge{display:inline-block;background:var(--q-accent);color:#1d1d1f;border-radius:999px;padding:.25rem .9rem;font-size:.85rem;font-weight:700;margin-bottom:1rem}
        h1{font-size:clamp(1.8rem,5vw,2.8rem);margin:0 0 1rem;line-height:1.3}
        p{font-size:1.1rem;opacity:.9;line-height:1.8;margin:0 auto;white-space:pre-line}
        .count{display:flex;gap:.75rem;justify-content:center;margin:2rem 0 0;flex-wrap:wrap;direction:ltr}
        [dir=rtl] .count{direction:rtl}
        .count div{background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.18);border-radius:14px;padding:.9rem 1rem;min-width:84px}
        .count strong{display:block;font-size:2rem;font-variant-numeric:tabular-nums}
        .count span{font-size:.85rem;opacity:.8}
        .contact{margin-top:2rem;opacity:.85}
        .contact a{color:#fff}
    </style>
</head>
<body class="qalam-maintenance qalam-maintenance--{{ $mode }}">
<main>
    @if ($logo)
        <img class="logo" src="{{ $logo }}" alt="{{ $site }}">
    @else
        <div class="site">{{ $site }}</div>
    @endif
    <div class="badge">{{ __('maintenance.page.'.$mode.'_badge') }}</div>
    <h1>{{ $title }}</h1>
    <p>{{ $message }}</p>
    @if ($launch)
        <div class="count" data-launch="{{ $launch }}" aria-live="polite">
            <div><strong data-u="d">0</strong><span>{{ __('maintenance.page.days') }}</span></div>
            <div><strong data-u="h">0</strong><span>{{ __('maintenance.page.hours') }}</span></div>
            <div><strong data-u="m">0</strong><span>{{ __('maintenance.page.minutes') }}</span></div>
            <div><strong data-u="s">0</strong><span>{{ __('maintenance.page.seconds') }}</span></div>
        </div>
        <script nonce="{{ \App\Core\Security\Csp::nonce() }}">
            (function () {
                var box = document.querySelector('[data-launch]'), end = new Date(box.getAttribute('data-launch')).getTime();
                function tick() {
                    var left = Math.max(0, Math.floor((end - Date.now()) / 1000));
                    var v = {d: Math.floor(left / 86400), h: Math.floor(left % 86400 / 3600), m: Math.floor(left % 3600 / 60), s: left % 60};
                    Object.keys(v).forEach(function (k) { box.querySelector('[data-u="' + k + '"]').textContent = v[k]; });
                    if (left === 0) { setTimeout(function () { location.reload(); }, 3000); return; }
                    setTimeout(tick, 1000);
                }
                tick();
            })();
        </script>
    @endif
    @if ($contact !== '')
        <div class="contact">
            {{ __('maintenance.page.contact') }}
            @if (filter_var($contact, FILTER_VALIDATE_EMAIL))
                <a href="mailto:{{ $contact }}" dir="ltr">{{ $contact }}</a>
            @else
                <a href="tel:{{ preg_replace('/[^0-9+]/', '', $contact) }}" dir="ltr">{{ $contact }}</a>
            @endif
        </div>
    @endif
</main>
</body>
</html>
