@if ($links !== [])
<div class="qml-suggest" data-q-dock="bar" data-q-dock-order="20" hidden>
    <style>
        [hidden]{display:none!important}
        .qml-suggest{position:fixed;inset-inline:0;bottom:0;z-index:45;display:flex;justify-content:center;gap:.8rem;align-items:center;padding:.7rem 1rem;background:#111827;color:#fff;font-size:.92rem}
        .qml-suggest a{color:#fff;font-weight:700}
        .qml-suggest button{background:none;border:0;color:#fff;opacity:.7;font-size:1.2rem;cursor:pointer;line-height:1}
    </style>
    <span data-qml-text></span>
    <button type="button" data-qml-close aria-label="×">×</button>
</div>
<script nonce="{{ \App\Core\Security\Csp::nonce() }}">
    (function () {
        var links = @json($links), current = @json($current), box = document.querySelector('.qml-suggest');
        if (!box || document.querySelector('.qml-notice')) return;
        try { if (localStorage.getItem('qml-dismissed')) return; } catch (e) {}
        var wanted = (navigator.languages || [navigator.language || '']).map(function (l) { return String(l).slice(0, 2).toLowerCase(); });
        if (wanted[0] === current) return;
        var match = null;
        for (var i = 0; i < wanted.length && !match; i++) { if (wanted[i] === current) return; if (links[wanted[i]]) match = links[wanted[i]]; }
        if (!match) return;
        var text = box.querySelector('[data-qml-text]'), a = document.createElement('a');
        a.href = match.url; a.textContent = match.text; text.dir = match.dir; text.appendChild(a);
        box.hidden = false;
        box.querySelector('[data-qml-close]').addEventListener('click', function () { box.hidden = true; try { localStorage.setItem('qml-dismissed', '1'); } catch (e) {} });
    })();
</script>
@endif
