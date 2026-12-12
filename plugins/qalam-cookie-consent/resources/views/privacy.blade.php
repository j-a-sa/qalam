<x-filament-panels::page>
    @php($overview = $this->overview())
    @php($t = fn (string $key, array $r = []) => __('qalam-cookie-consent::messages.privacy_'.$key, $r))

    <x-filament::section>
        <p style="font-size:.9rem">{{ $t('intro') }}</p>
        <p style="margin-top:.6rem;font-size:.9rem;font-weight:600;color:var(--warning-700,#b45309)">{{ $t('disclaimer') }}</p>
    </x-filament::section>

    <form wire:submit.prevent>
        {{ $this->form }}
    </form>

    <x-filament::section :heading="$t('services')">
        @if ($overview['services'] === [])
            <p style="font-size:.9rem;opacity:.75">{{ $t('services_none') }}</p>
        @else
            <ul style="display:grid;gap:.25rem;list-style:disc;padding-inline-start:1.25rem;font-size:.9rem">
                @foreach ($overview['services'] as $service)
                    <li>{{ $service }}</li>
                @endforeach
            </ul>
        @endif
    </x-filament::section>

    @if ($overview['pages'] !== [])
        <x-filament::section :heading="$t('pages')">
            <ul style="display:grid;gap:.35rem;font-size:.9rem">
                @foreach ($overview['pages'] as $locale => $page)
                    <li>
                        {{ $page->title }} ({{ $locale }}) · {{ __('content.status.'.$page->status) }}
                        <x-filament::link :href="\App\Filament\Resources\Pages\PageResource::getUrl('edit', ['record' => $page])">{{ $t('edit') }}</x-filament::link>
                    </li>
                @endforeach
            </ul>
        </x-filament::section>
    @endif

    <div>
        {{ $this->generateAction }}
    </div>

    <x-filament-actions::modals />
</x-filament-panels::page>
