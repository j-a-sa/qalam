<x-filament::modal id="market-item" width="4xl" x-on:modal-closed.window="if ($event.detail.id === 'market-item') $wire.closeDetails()">
    @if ($detail === null)
        <div class="qa-mi-loading">{{ __('market.item.loading') }}</div>
    @elseif ($detail['error'])
        <p>{{ __('market.errors.'.($detail['error'] === 'unreachable' ? 'unreachable' : 'server')) }}</p>
    @else
        <x-slot name="heading">{{ $detail['name'] }}</x-slot>
        <x-slot name="description">
            {{ __('plugins.by', ['author' => $detail['developer']]) }} · <bdi dir="ltr">{{ $detail['version'] }}</bdi> · {{ __('market.downloads', ['count' => number_format($detail['downloads'])]) }}
            @if ($detail['installs'] > 0) · {{ __('market.active_sites', ['count' => number_format($detail['installs'])]) }}@endif
            @if ($detail['rating']) · <span class="qa-mi-stars">★ {{ number_format($detail['rating']['average'], 1) }}</span> ({{ trans_choice('market.item.reviews', $detail['rating']['count'], ['count' => number_format($detail['rating']['count'])]) }})@endif
        </x-slot>

        <div class="qa-mi" x-data="{ shot: null }">
            @if ($detail['notice'])
                <p role="note" class="qa-mi-notice"><strong>{{ __('market.deprecated') }}:</strong> {{ $detail['notice'] }}</p>
            @endif

            @if ($detail['screenshots'] !== [])
                <div class="qa-mi-shots">
                    @foreach ($detail['screenshots'] as $i => $url)
                        <button type="button" class="qa-mi-shot" x-on:click="shot = @js($url)" aria-label="{{ __('market.item.screenshot', ['number' => $i + 1]) }}">
                            <img src="{{ $url }}" alt="" loading="lazy" referrerpolicy="no-referrer">
                        </button>
                    @endforeach
                </div>
                <div class="qa-mi-lightbox" x-show="shot" x-cloak x-on:click="shot = null" x-on:keydown.escape.window="shot = null">
                    <img x-bind:src="shot" alt="" referrerpolicy="no-referrer">
                </div>
            @endif

            <div class="qa-mi-grid">
                <div class="qa-mi-main">
                    @if ($detail['summary'])
                        <p class="qa-mi-summary">{{ $detail['summary'] }}</p>
                    @endif
                    @if ($detail['description'])
                        <div class="qa-mi-text">{{ $detail['description'] }}</div>
                    @endif

                    @if ($detail['history'] !== [])
                        <h4 class="qa-mi-h">{{ __('market.item.changelog') }}</h4>
                        <ol class="qa-mi-history">
                            @foreach ($detail['history'] as $change)
                                <li class="{{ $change['new'] ? 'is-new' : '' }}">
                                    <div class="qa-mi-ver">
                                        <bdi dir="ltr">{{ $change['version'] }}</bdi>
                                        @if ($change['date'])<span>{{ $change['date'] }}</span>@endif
                                        @if ($change['new'])<span class="qa-pill qa-pill-success">{{ __('market.item.new_for_you') }}</span>@endif
                                    </div>
                                    @if ($change['text'] !== '')
                                        <div class="qa-mi-text">{{ $change['text'] }}</div>
                                    @endif
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </div>

                <aside class="qa-mi-side">
                    <dl>
                        @if ($detail['installed'])
                            <dt>{{ __('market.item.installed_version') }}</dt><dd><bdi dir="ltr">{{ $detail['installed'] }}</bdi></dd>
                        @endif
                        <dt>{{ __('market.item.latest') }}</dt><dd><bdi dir="ltr">{{ $detail['version'] }}</bdi></dd>
                        @if ($detail['requiresQalam'])
                            <dt>{{ __('market.item.requires_qalam') }}</dt>
                            <dd><bdi dir="ltr">{{ $detail['requiresQalam'] }}</bdi>
                                @if ($detail['compatible'] === true)
                                    <span class="qa-pill qa-pill-success">{{ __('market.item.compatible') }}</span>
                                @elseif ($detail['compatible'] === false)
                                    <span class="qa-pill qa-pill-danger">{{ __('market.item.incompatible', ['version' => config('qalam.version')]) }}</span>
                                @endif
                            </dd>
                        @endif
                        @if ($detail['requiresPhp'])
                            <dt>{{ __('market.item.requires_php') }}</dt><dd><bdi dir="ltr">{{ $detail['requiresPhp'] }}</bdi></dd>
                        @endif
                        @if ($detail['updatedAt'])
                            <dt>{{ __('market.item.updated') }}</dt><dd>{{ $detail['updatedAt'] }}</dd>
                        @endif
                    </dl>

                    <div class="qa-mi-actions">
                        @if ($detail['state'] === 'installed')
                            <span class="qa-pill qa-pill-success">{{ __('market.installed') }}</span>
                        @elseif ($detail['state'] === 'builtin')
                            <span class="qa-pill qa-pill-gray">{{ __('plugins.built_in') }}</span>
                        @elseif (! ($detail['notice'] && $detail['state'] === 'install') && $detail['compatible'] !== false)
                            <x-filament::button wire:click="install('{{ $detail['slug'] }}', '{{ $detail['type'] }}')" wire:loading.attr="disabled" wire:target="install">
                                {{ $detail['state'] === 'update' ? __('market.update') : __('market.install') }}
                            </x-filament::button>
                        @endif
                        @if ($detail['preview'])
                            <a href="{{ $detail['preview'] }}" target="_blank" rel="noopener" class="qa-btn">{{ __('themes.live_preview.live') }}</a>
                        @endif
                        @if ($detail['url'])
                            <a href="{{ $detail['url'] }}" target="_blank" rel="noopener" class="qa-btn">{{ __('market.item.open_market') }}</a>
                        @endif
                        @if ($detail['homepage'])
                            <a href="{{ $detail['homepage'] }}" target="_blank" rel="noopener nofollow" class="qa-btn">{{ __('market.item.homepage') }}</a>
                        @endif
                    </div>
                </aside>
            </div>
        </div>
    @endif
</x-filament::modal>
