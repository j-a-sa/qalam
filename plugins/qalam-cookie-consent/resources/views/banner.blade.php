<div id="qalam-consent" data-q-dock="{{ $layout === 'bar' ? 'bar' : 'start' }}" data-q-dock-order="{{ $layout === 'bar' ? 10 : 1 }}" class="qcc qcc-{{ $layout }}" dir="{{ $dir }}" role="dialog" aria-live="polite" aria-label="{{ __('qalam-cookie-consent::messages.title') }}" hidden>
    <style>
        [hidden]{display:none!important}
        #qalam-consent{position:fixed;z-index:9995;background:#fff;color:#1d1d1f;box-shadow:0 -6px 30px rgba(0,0,0,.15);font-size:.92rem;line-height:1.7}
        #qalam-consent.qcc-bar{inset-inline:0;bottom:0;padding:1rem 1.25rem}
        #qalam-consent.qcc-box{bottom:16px;inset-inline-start:16px;max-width:400px;border-radius:14px;padding:1.1rem 1.2rem}
        #qalam-consent .qcc-wrap{max-width:1100px;margin:0 auto;display:flex;gap:1rem;align-items:center;justify-content:space-between;flex-wrap:wrap}
        #qalam-consent.qcc-box .qcc-wrap{display:block}
        #qalam-consent p{margin:0;flex:1;min-width:260px}
        #qalam-consent a{color:inherit;text-decoration:underline}
        #qalam-consent .qcc-actions{display:flex;gap:.5rem;flex-wrap:wrap;margin-top:.25rem}
        #qalam-consent button{border-radius:.55rem;padding:.55rem 1rem;font:inherit;font-weight:600;cursor:pointer;border:1px solid #1d1d1f;background:#fff;color:#1d1d1f}
        #qalam-consent button.qcc-primary{background:var(--q-primary,#0f3d3e);border-color:var(--q-primary,#0f3d3e);color:#fff}
        #qalam-consent .qcc-prefs{width:100%;margin-top:.75rem;display:grid;gap:.5rem}
        #qalam-consent .qcc-prefs label{display:flex;gap:.6rem;align-items:flex-start}
        #qalam-consent .qcc-prefs small{display:block;opacity:.7}
        #qalam-consent .qcc-prefs details{font-size:.82rem;margin-top:.2rem}
        #qalam-consent .qcc-prefs summary{cursor:pointer;opacity:.8}
        #qalam-consent .qcc-prefs ul{margin:.25rem 0 0;padding-inline-start:1.1rem;max-height:9rem;overflow:auto}
        #qalam-consent .qcc-prefs code{direction:ltr;unicode-bidi:embed}
    </style>
    <div class="qcc-wrap">
        <p>{{ $text }} @if ($privacy)<a href="{{ $privacy }}">{{ __('qalam-cookie-consent::messages.privacy') }}</a>@endif</p>
        <div class="qcc-actions">
            <button type="button" class="qcc-primary" data-qcc="all">{{ __('qalam-cookie-consent::messages.accept') }}</button>
            @if ($reject)<button type="button" data-qcc="none">{{ __('qalam-cookie-consent::messages.reject') }}</button>@endif
            @if ($categories !== [])<button type="button" data-qcc="customize">{{ __('qalam-cookie-consent::messages.customize') }}</button>@endif
        </div>
        <div class="qcc-prefs" hidden>
            <label><input type="checkbox" checked disabled> <span><strong>{{ __('qalam-cookie-consent::messages.necessary') }}</strong><small>{{ __('qalam-cookie-consent::messages.necessary_help') }}</small>@include('qalam-cookie-consent::cookies', ['rows' => $lists['necessary'] ?? []])</span></label>
            @foreach ($categories as $category)
                <label><input type="checkbox" data-qcc-cat="{{ $category }}"> <span><strong>{{ __('qalam-cookie-consent::messages.'.$category) }}</strong><small>{{ __('qalam-cookie-consent::messages.'.$category.'_help') }}</small>@include('qalam-cookie-consent::cookies', ['rows' => $lists[$category] ?? []])</span></label>
            @endforeach
            <div><button type="button" class="qcc-primary" data-qcc="save">{{ __('qalam-cookie-consent::messages.save') }}</button></div>
        </div>
    </div>
    <script nonce="{{ \App\Core\Security\Csp::nonce() }}">
        (function () {
            var root = document.getElementById('qalam-consent');
            if (!root || root.dataset.ready) return;
            root.dataset.ready = '1';
            var cats = @json($categories), known = @json($known), version = {{ $version }}, days = {{ $days }}, name = @json($cookie);
            function activate(state) {
                document.querySelectorAll('script[type="text/plain"][data-qalam-consent]').forEach(function (old) {
                    if (!window.qalamConsent.has(old.getAttribute('data-qalam-consent'))) return;
                    var s = document.createElement('script');
                    Array.prototype.forEach.call(old.attributes, function (a) { if (a.name !== 'type' && a.name !== 'data-qalam-consent') s.setAttribute(a.name, a.value); });
                    s.text = old.text;
                    old.parentNode.replaceChild(s, old);
                });
            }
            function store(state) {
                state.v = version; state.t = Date.now();
                document.cookie = name + '=' + encodeURIComponent(JSON.stringify(state)) + ';path=/;max-age=' + (days * 86400) + ';SameSite=Lax' + (location.protocol === 'https:' ? ';Secure' : '');
                window.qalamConsent.state = state;
                root.hidden = true;
                activate(state);
                document.dispatchEvent(new CustomEvent('qalam:consent', {detail: state}));
            }
            // "Accept all" grants every known category, including ones the banner does not offer.
            function choose(all) { var s = {necessary: true, all: !!all}; known.concat(cats).forEach(function (c) { s[c] = !!all; }); store(s); }
            root.addEventListener('click', function (e) {
                var b = e.target.closest('[data-qcc]'); if (!b) return;
                var a = b.getAttribute('data-qcc');
                if (a === 'all') choose(true);
                if (a === 'none') choose(false);
                if (a === 'customize') root.querySelector('.qcc-prefs').hidden = false;
                if (a === 'save') { var s = {necessary: true}; root.querySelectorAll('[data-qcc-cat]').forEach(function (i) { s[i.getAttribute('data-qcc-cat')] = i.checked; }); store(s); }
            });
            document.addEventListener('click', function (e) {
                if (!e.target.closest('[data-qalam-consent-open]')) return;
                e.preventDefault();
                var st = window.qalamConsent.state || {};
                root.querySelectorAll('[data-qcc-cat]').forEach(function (i) { i.checked = !!st[i.getAttribute('data-qcc-cat')]; });
                root.querySelector('.qcc-prefs').hidden = false;
                root.hidden = false;
            });
            if (window.qalamConsent.state) { activate(window.qalamConsent.state); } else { root.hidden = false; }
        })();
    </script>
    @if ($report)
        <script nonce="{{ \App\Core\Security\Csp::nonce() }}">
            (function () {
                var url = @json($report['url']), token = @json($report['token']);
                function send() {
                    try {
                        var names = document.cookie.split(';').map(function (c) { return c.split('=')[0].trim(); }).filter(Boolean).sort(), key = names.join(',');
                        if (!names.length || sessionStorage.getItem('qcc-seen') === key) return;
                        sessionStorage.setItem('qcc-seen', key);
                        fetch(url, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token}, body: JSON.stringify({names: names})});
                    } catch (e) {}
                }
                window.addEventListener('load', function () { setTimeout(send, 4000); });
                document.addEventListener('qalam:consent', function () { setTimeout(send, 4000); });
            })();
        </script>
    @endif
</div>
