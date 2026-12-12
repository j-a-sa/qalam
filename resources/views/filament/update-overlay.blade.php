@php
    $qaConfig = [
        'urls' => [
            'show' => route('admin.update-progress.show'),
            'continue' => route('admin.update-progress.continue'),
            'dismiss' => route('admin.update-progress.dismiss'),
            'updates' => \App\Filament\Pages\Updates::getUrl(),
        ],
        'csrf' => csrf_token(),
        'state' => \App\Support\UpdateProgress::get(),
        'steps' => \App\Support\UpdateProgress::steps(),
        'text' => [
            'running' => __('updates.progress.title_running'),
            'success' => __('updates.progress.title_success', ['to' => '__TO__']),
            'failed' => __('updates.progress.title_failed'),
            'preparing' => __('updates.progress.preparing'),
            'restarting' => __('updates.progress.restarting'),
            'elapsed' => __('updates.progress.elapsed'),
        ],
    ];
@endphp
<div x-data="qalamUpdate(@js($qaConfig))" x-on:qalam-update-started.window="begin()" x-cloak>
    <template x-if="open">
        <div class="qa-upd-backdrop" x-trap.noscroll.inert="open" role="dialog" aria-modal="true" aria-labelledby="qa-upd-title" aria-describedby="qa-upd-current">
            <div class="qa-upd-card" x-bind:data-status="state.status">
                <div class="qa-upd-head">
                    <span class="qa-upd-chip" aria-hidden="true">
                        <svg x-show="state.status === 'running'" class="qa-upd-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M21 12a9 9 0 1 1-6.2-8.56"/></svg>
                        <svg x-show="state.status === 'success'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
                        <svg x-show="state.status === 'failed'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 9v4m0 4h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/></svg>
                    </span>
                    <div style="min-width:0">
                        <h2 id="qa-upd-title" class="qa-upd-title" x-text="title()"></h2>
                        <p class="qa-upd-versions"><bdi x-text="state.from"></bdi> {{ qalam_dir() === 'rtl' ? '←' : '→' }} <bdi x-text="state.to"></bdi></p>
                    </div>
                </div>

                <div class="qa-upd-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" x-bind:aria-valuenow="state.percent" x-bind:aria-label="title()">
                    <span x-bind:style="'inline-size:' + Math.max(state.percent, 3) + '%'"></span>
                </div>

                <div class="qa-upd-meta">
                    <span id="qa-upd-current" aria-live="polite" x-text="current()"></span>
                    <span><bdi x-text="state.percent + '%'"></bdi> · <bdi x-text="elapsed()"></bdi> <span x-text="text.elapsed"></span></span>
                </div>

                <ol class="qa-upd-steps">
                    <template x-for="key in Object.keys(steps)" x-bind:key="key">
                        <li x-bind:data-step="stepState(key)">
                            <span class="qa-upd-dot" aria-hidden="true"></span>
                            <span x-text="steps[key]"></span>
                        </li>
                    </template>
                </ol>

                <p class="qa-upd-note qa-upd-warn" x-show="state.status === 'running'">{{ __('updates.progress.keep_open') }}</p>
                <p class="qa-upd-note qa-upd-error" role="alert" x-show="state.status === 'failed'" x-text="state.error"></p>

                <div class="qa-upd-actions" x-show="state.status !== 'running'">
                    <button type="button" class="qa-btn qa-btn-primary" x-show="state.status === 'success'" x-on:click="reload()">{{ __('updates.progress.reload_now') }}</button>
                    <button type="button" class="qa-btn" x-show="state.status === 'failed'" x-on:click="dismiss(false)">{{ __('updates.progress.close') }}</button>
                    <button type="button" class="qa-btn qa-btn-primary" x-show="state.status === 'failed'" x-on:click="dismiss(true)">{{ __('updates.progress.retry') }}</button>
                </div>
            </div>
        </div>
    </template>
</div>
<script>
    window.qalamUpdate = window.qalamUpdate || function (config) {
        return {
            open: false,
            state: config.state,
            steps: config.steps,
            text: config.text,
            restarting: false,
            continuing: false,
            timer: null,
            clock: 0,
            guard: function (event) { event.preventDefault(); event.returnValue = true; },
            init: function () {
                var self = this;
                setInterval(function () { self.clock++; }, 1000);
                if (this.state.status === 'running' || this.state.status === 'failed') {
                    this.show();
                }
            },
            begin: function () {
                this.state = Object.assign({}, this.state, { status: 'running', percent: 0, index: -1, step: null, stage: 'queued', error: null, finished_at: null, started_at: Math.floor(Date.now() / 1000) });
                this.show();
            },
            show: function () {
                this.open = true;
                if (this.state.status === 'running') {
                    window.addEventListener('beforeunload', this.guard);
                    this.poll();
                }
            },
            stop: function () {
                clearTimeout(this.timer);
                this.timer = null;
                window.removeEventListener('beforeunload', this.guard);
            },
            request: function (url, method) {
                return fetch(url, {
                    method: method || 'GET',
                    cache: 'no-store',
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': config.csrf, 'X-Requested-With': 'XMLHttpRequest' }
                }).then(function (response) {
                    if (! response.ok) {
                        throw new Error('http ' + response.status);
                    }

                    return response.json();
                });
            },
            apply: function (data) {
                var self = this;
                this.restarting = false;
                if (data && data.state) { this.state = data.state; }
                if (data && data.steps) { this.steps = data.steps; }
                if (this.state.status === 'success') {
                    this.stop();
                    setTimeout(function () { self.reload(); }, 3000);
                } else if (this.state.status === 'failed') {
                    this.stop();
                } else if (this.state.stage === 'staged' && ! this.continuing) {
                    this.finishStaged();
                }
            },
            poll: function () {
                var self = this;
                clearTimeout(this.timer);
                this.timer = setTimeout(function () {
                    self.request(config.urls.show)
                        .then(function (data) { self.apply(data); }, function () { self.restarting = true; })
                        .finally(function () { if (self.state.status === 'running') { self.poll(); } });
                }, 1200);
            },
            finishStaged: function () {
                var self = this;
                this.continuing = true;
                this.request(config.urls.continue, 'POST')
                    .then(function (data) { self.apply(data); }, function () { self.restarting = true; })
                    .finally(function () { self.continuing = false; });
            },
            dismiss: function (retry) {
                var self = this;
                this.request(config.urls.dismiss, 'POST').catch(function () {}).finally(function () {
                    self.open = false;
                    if (retry) { window.location.assign(config.urls.updates); }
                });
            },
            reload: function () {
                this.stop();
                window.location.reload();
            },
            title: function () {
                if (this.state.status === 'success') { return this.text.success.replace('__TO__', this.state.to || ''); }

                return this.state.status === 'failed' ? this.text.failed : this.text.running;
            },
            current: function () {
                if (this.restarting && this.state.status === 'running') { return this.text.restarting; }

                return this.state.step && this.steps[this.state.step] ? this.steps[this.state.step] : this.text.preparing;
            },
            stepState: function (key) {
                var index = Object.keys(this.steps).indexOf(key);
                if (this.state.status === 'success' || index < this.state.index) { return 'done'; }
                if (index === this.state.index) { return this.state.status === 'failed' ? 'failed' : 'active'; }

                return 'pending';
            },
            elapsed: function () {
                var tick = this.clock;
                var end = this.state.finished_at || Math.floor(Date.now() / 1000);
                var seconds = Math.max(0, end - (this.state.started_at || end)) + tick * 0;

                return Math.floor(seconds / 60) + ':' + String(seconds % 60).padStart(2, '0');
            }
        };
    };
</script>
