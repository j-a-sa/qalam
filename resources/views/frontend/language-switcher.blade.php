<div class="qml-switch qml-switch--{{ $variant }}"@if ($variant === 'floating') data-q-dock="start" data-q-dock-order="30"@endif>
    <style>
        .qml-switch{display:flex;gap:.25rem;align-items:center;font-size:.85rem}
        .qml-switch a,.qml-switch span{padding:.3rem .6rem;border-radius:999px;text-decoration:none;color:inherit;line-height:1.2}
        .qml-switch a{opacity:.75}
        .qml-switch a:hover{opacity:1;background:rgba(0,0,0,.06)}
        .qml-switch [aria-current]{background:var(--q-primary,#0f3d3e);color:#fff;font-weight:600}
        .qml-switch--footer{justify-content:center;margin:0 0 1rem}
        .qml-switch--floating{position:fixed;bottom:1rem;inset-inline-start:1rem;z-index:40;background:var(--q-surface,#fff);padding:.3rem;border-radius:999px;box-shadow:0 4px 18px rgba(0,0,0,.14)}
    </style>
    @foreach ($links as $link)
        @if ($link['current'])
            <span aria-current="true" lang="{{ $link['code'] }}">{{ $link['name'] }}</span>
        @else
            <a href="{{ $link['url'] }}" hreflang="{{ $link['code'] }}" lang="{{ $link['code'] }}" dir="{{ qalam_dir($link['code']) }}">{{ $link['name'] }}</a>
        @endif
    @endforeach
</div>
