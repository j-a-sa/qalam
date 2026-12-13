@php
    $code = trim($__env->yieldContent('code'));
    $known = in_array($code, ['401', '402', '403', '404', '419', '429', '500', '503'], true);
    $title = $known ? __('errors.titles.'.$code) : trim($__env->yieldContent('title'));
    $ownMessage = $code === '403' && isset($exception) && $exception->getMessage() !== '';
    $message = $known && ! $ownMessage ? __('errors.messages.'.$code) : trim($__env->yieldContent('message'));
    $adminPath = trim((string) rescue(fn () => \Filament\Facades\Filament::getPanel('admin')->getPath(), 'admin', false), '/');
    $inAdmin = $adminPath !== '' && request()->is($adminPath, $adminPath.'/*');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ qalam_dir() }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{{ $code }} · {{ $title }}</title>
<style>
:root{color-scheme:light dark;--bg:#f8f7f4;--card:#fff;--text:#0f172a;--muted:#64748b;--accent:#0a8a9c;--border:#e2e8f0}
@media (prefers-color-scheme:dark){:root{--bg:#0b1218;--card:#111c24;--text:#e2e8f0;--muted:#94a3b8;--border:#1e2a33}}
*{box-sizing:border-box}
body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:1.5rem;background:var(--bg);color:var(--text);font-family:"IBM Plex Sans Arabic",system-ui,-apple-system,"Segoe UI",Tahoma,sans-serif;line-height:1.6}
main{width:100%;max-width:440px;padding:2.5rem 2rem;text-align:center;background:var(--card);border:1px solid var(--border);border-radius:16px}
.code{margin:0;font-size:3.5rem;font-weight:700;line-height:1;color:var(--accent)}
h1{margin:.75rem 0 .5rem;font-size:1.35rem}
p{margin:0 0 1.75rem;color:var(--muted)}
a{display:inline-block;padding:.6rem 1.25rem;border-radius:10px;background:var(--accent);color:#fff;text-decoration:none;font-weight:600}
a:hover{filter:brightness(1.1)}
</style>
</head>
<body>
<main>
<p class="code">{{ $code }}</p>
<h1>{{ $title }}</h1>
<p>{{ $message }}</p>
<a href="{{ $inAdmin ? url($adminPath) : url('/') }}">{{ $inAdmin ? __('errors.dashboard') : __('errors.home') }}</a>
</main>
</body>
</html>
