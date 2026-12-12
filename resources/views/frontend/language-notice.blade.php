<div class="q-wrap qml-notice" style="margin-block:0 1.25rem">
    <p style="margin:0;padding:.65rem 1rem;border-radius:.6rem;background:rgba(0,0,0,.04);font-size:.92rem">
        @foreach ($links as $link)
            <a href="{{ $link['url'] }}" hreflang="{{ $link['code'] }}" lang="{{ $link['code'] }}" dir="{{ qalam_dir($link['code']) }}">{{ __('frontend.languages.read_in', ['language' => $link['name']], $link['code']) }}</a>@if (! $loop->last) · @endif
        @endforeach
    </p>
</div>
