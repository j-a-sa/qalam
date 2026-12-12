<?php

declare(strict_types=1);

namespace App\Themes;

class Dock
{
    public static function script(): string
    {
        return <<<'HTML'
<style>[data-q-dock]{transition:bottom .25s ease,opacity .2s ease}[data-q-dock][data-q-dock-muted]{opacity:0!important;pointer-events:none!important}</style>
<script>
(function () {
    if (window.QalamDock) return;
    var gap = 12, edge = 16, queued = false;
    function visible(el) { return !el.hidden && el.getClientRects().length > 0 && getComputedStyle(el).visibility !== 'hidden'; }
    function side(el) {
        var s = el.getAttribute('data-q-dock'), rtl = (document.documentElement.dir || 'ltr') === 'rtl';
        if (s === 'start') return rtl ? 'right' : 'left';
        if (s === 'end') return rtl ? 'left' : 'right';
        return s;
    }
    function order(el) { return parseInt(el.getAttribute('data-q-dock-order') || '50', 10); }
    function open(el) {
        var panels = el.querySelectorAll('[data-q-dock-panel]');
        for (var i = 0; i < panels.length; i++) if (visible(panels[i])) return true;
        return false;
    }
    function layout() {
        queued = false;
        var all = Array.prototype.slice.call(document.querySelectorAll('[data-q-dock]')).filter(visible);
        var bars = all.filter(function (el) { return el.getAttribute('data-q-dock') === 'bar'; }).sort(function (a, b) { return order(a) - order(b); });
        var base = 0;
        bars.forEach(function (el) { el.style.bottom = base + 'px'; base += el.offsetHeight; });
        var top = 0, root = document.documentElement;
        all.filter(function (el) { return el.getAttribute('data-q-dock') === 'top'; }).sort(function (a, b) { return order(a) - order(b); }).forEach(function (el) { el.style.top = top + 'px'; top += el.offsetHeight; });
        root.style.setProperty('--q-dock-top', top + 'px');
        root.style.setProperty('--q-dock-bottom', base + 'px');
        if (top) { document.body.style.paddingTop = top + 'px'; document.body.setAttribute('data-q-dock-pad', ''); }
        else if (document.body.hasAttribute('data-q-dock-pad')) { document.body.style.paddingTop = ''; document.body.removeAttribute('data-q-dock-pad'); }
        var vh = window.innerHeight;
        ['left', 'right'].forEach(function (s) {
            var items = all.filter(function (el) { return side(el) === s; }).sort(function (a, b) { return order(a) - order(b); });
            var y = base + edge, active = items.filter(open)[0] || null;
            items.forEach(function (el) {
                el.style.bottom = y + 'px';
                el.style.setProperty('--q-dock-room', Math.max(220, vh - y - edge) + 'px');
                if (active && el !== active) el.setAttribute('data-q-dock-muted', ''); else el.removeAttribute('data-q-dock-muted');
                el.style.zIndex = el === active ? '9998' : '';
                y += el.offsetHeight + gap;
            });
        });
    }
    function queue() { if (!queued) { queued = true; setTimeout(layout, 30); } }
    window.QalamDock = { refresh: queue };
    new MutationObserver(queue).observe(document.body, { subtree: true, childList: true, attributes: true, attributeFilter: ['hidden', 'class', 'open'] });
    window.addEventListener('resize', queue);
    if (window.ResizeObserver) { var ro = new ResizeObserver(queue); document.querySelectorAll('[data-q-dock]').forEach(function (el) { ro.observe(el); }); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', queue); else queue();
    window.addEventListener('load', queue);
})();
</script>
HTML;
    }
}
