@php($analysis = $getAnalysis())
@php($labels = ['seo' => __('qalam-seo::analysis.seo'), 'readability' => __('qalam-seo::analysis.readability')])
@php($ratings = __('qalam-seo::analysis.ratings'))
<div
    class="qseo-analysis"
    x-data="{
        result: null,
        timer: null,
        stale: false,
        shown: false,
        observer: null,
        labels: @js($labels),
        ratings: @js($ratings),
        init() {
            this.observer = new IntersectionObserver((entries) => {
                this.shown = entries.some((entry) => entry.isIntersecting);
                if (this.shown && this.stale) this.queue(0);
            });
            this.observer.observe(this.$el);
        },
        destroy() { clearTimeout(this.timer); if (this.observer) this.observer.disconnect() },
        changed(event) {
            const form = this.$el.closest('form');
            if (form && ! form.contains(event.target)) return;
            this.stale = true;
            if (this.shown) this.queue(1200);
        },
        queue(delay) { clearTimeout(this.timer); this.timer = setTimeout(() => this.refresh(), delay) },
        refresh() { this.stale = false; $callSchemaComponentMethod('analyze').then((r) => { if (r && r.seo) this.result = r }) },
    }"
    x-on:input.window="changed($event)"
    x-on:change.window="changed($event)"
>
    <style>
        .qseo-analysis{font-size:.875rem}
        .qseo-groups{display:flex;flex-direction:column;gap:1rem}
        .qseo-head{display:flex;align-items:center;gap:.5rem;font-weight:600;margin-bottom:.375rem}
        .qseo-score{margin-inline-start:auto;font-weight:400;opacity:.75;font-variant-numeric:tabular-nums}
        .qseo-list{display:flex;flex-direction:column;gap:.375rem}
        .qseo-list li{display:flex;align-items:flex-start;gap:.5rem;line-height:1.4}
        .qseo-dot{flex:none;display:inline-block;width:.625rem;height:.625rem;border-radius:9999px;margin-top:.3rem;background:#9ca3af}
        .qseo-head .qseo-dot{margin-top:0}
        .qseo-good{background:#16a34a}
        .qseo-ok{background:#f59e0b}
        .qseo-bad{background:#dc2626}
    </style>

    <div x-show="! result" class="qseo-groups">
        @foreach (['seo', 'readability'] as $group)
            <div class="qseo-group">
                <div class="qseo-head">
                    <span class="qseo-dot qseo-{{ $analysis[$group]['rating'] }}" title="{{ $ratings[$analysis[$group]['rating']] }}"></span>
                    <span>{{ $labels[$group] }}</span>
                    <span class="qseo-score">{{ $analysis[$group]['score'] }}/100</span>
                </div>
                <ul class="qseo-list">
                    @foreach ($analysis[$group]['checks'] as $check)
                        <li data-check="{{ $check['id'] }}"><span class="qseo-dot qseo-{{ $check['rating'] }}" title="{{ $ratings[$check['rating']] }}"></span><span dir="auto">{{ $check['message'] }}</span></li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </div>

    <template x-if="result">
        <div class="qseo-groups">
            <template x-for="group in ['seo', 'readability']" :key="group">
                <div class="qseo-group">
                    <div class="qseo-head">
                        <span class="qseo-dot" :class="'qseo-' + result[group].rating" :title="ratings[result[group].rating]"></span>
                        <span x-text="labels[group]"></span>
                        <span class="qseo-score" x-text="result[group].score + '/100'"></span>
                    </div>
                    <ul class="qseo-list">
                        <template x-for="check in result[group].checks" :key="check.id">
                            <li :data-check="check.id"><span class="qseo-dot" :class="'qseo-' + check.rating" :title="ratings[check.rating]"></span><span dir="auto" x-text="check.message"></span></li>
                        </template>
                    </ul>
                </div>
            </template>
        </div>
    </template>
</div>
