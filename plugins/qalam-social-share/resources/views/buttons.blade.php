<div class="qss qss--{{ $variant }} qss--{{ $style }}{{ $variant === 'inline' ? ' q-wrap' : '' }}" data-qss-url="{{ $url }}" data-qss-title="{{ $title }}">
    <style>
        [hidden]{display:none!important}
        .qss{display:flex;flex-wrap:wrap;align-items:center;gap:.45rem;margin-block:1.25rem}
        .qss__title{font-weight:700;font-size:.9rem;margin-inline-end:.25rem}
        .qss a,.qss button{display:inline-flex;align-items:center;gap:.4rem;min-width:2.4rem;height:2.4rem;padding:0 .6rem;justify-content:center;border-radius:.6rem;border:0;color:#fff;font:inherit;font-size:.85rem;text-decoration:none;cursor:pointer;transition:transform .15s,opacity .15s}
        .qss a:hover,.qss button:hover{transform:translateY(-1px);opacity:.9}
        .qss svg{width:18px;height:18px;fill:currentColor}
        .qss--theme a,.qss--theme button{background:var(--q-primary,#0f3d3e)!important}
        .qss--outline a,.qss--outline button{background:transparent!important;color:inherit;border:1px solid rgba(0,0,0,.18)}
        .qss [data-qss-key=snapchat]{color:#111}
        .qss--floating{position:fixed;inset-inline-start:.6rem;top:50%;transform:translateY(-50%);flex-direction:column;z-index:30;margin:0}
        .qss--floating .qss__title{display:none}
        @media (max-width:760px){.qss--floating{top:auto;bottom:0;inset-inline:0;transform:none;flex-direction:row;justify-content:center;background:var(--q-surface,#fff);padding:.4rem;box-shadow:0 -2px 12px rgba(0,0,0,.08)}}
        .qss__done{font-size:.8rem;opacity:.7}
    </style>
    @if ($variant === 'inline')<span class="qss__title">{{ __('qalam-social-share::messages.share') }}</span>@endif
    @foreach ($buttons as $button)
        @if ($button['key'] === 'copy')
            <button type="button" data-qss-key="copy" data-qss-copy style="background:{{ $button['color'] }}" aria-label="{{ __('qalam-social-share::messages.copy') }}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $button['icon'] }}"/></svg>@if ($labels)<span>{{ __('qalam-social-share::messages.copy') }}</span>@endif</button>
        @else
            <a href="{{ $button['href'] }}" data-qss-key="{{ $button['key'] }}" target="_blank" rel="noopener nofollow" style="background:{{ $button['color'] }}" aria-label="{{ __('qalam-social-share::messages.share_on', ['network' => $button['name']]) }}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $button['icon'] }}"/></svg>@if ($labels)<span>{{ $button['name'] }}</span>@endif</a>
        @endif
    @endforeach
    <button type="button" data-qss-native hidden style="background:var(--q-primary,#0f3d3e)" aria-label="{{ __('qalam-social-share::messages.share') }}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 16a3 3 0 0 0-2.4 1.2L8.9 13.7a3 3 0 0 0 0-1.4l6.7-3.5A3 3 0 1 0 15 7c0 .2 0 .5.1.7L8.4 11.2a3 3 0 1 0 0 3.6l6.7 3.5A3 3 0 1 0 18 16z"/></svg></button>
    <span class="qss__done" data-qss-done hidden>{{ __('qalam-social-share::messages.copied') }}</span>
    <script nonce="{{ \App\Core\Security\Csp::nonce() }}">
        (function (root) {
            if (!root) return;
            var url = root.getAttribute('data-qss-url'), title = root.getAttribute('data-qss-title');
            var copy = root.querySelector('[data-qss-copy]'), native = root.querySelector('[data-qss-native]'), done = root.querySelector('[data-qss-done]');
            if (copy) copy.addEventListener('click', function () { (navigator.clipboard ? navigator.clipboard.writeText(url) : Promise.reject()).then(function () { done.hidden = false; setTimeout(function () { done.hidden = true; }, 1800); }); });
            if (navigator.share && matchMedia('(max-width: 760px)').matches) { native.hidden = false; native.addEventListener('click', function () { navigator.share({title: title, url: url}).catch(function () {}); }); }
        })(document.currentScript.parentElement);
    </script>
</div>
