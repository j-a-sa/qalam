<x-filament::tabs class="qa-hub-tabs" :label="$label">
    @foreach ($tabs as $tab)
        <x-filament::tabs.item tag="a" :href="$tab['url']" :active="$tab['active']">{{ $tab['label'] }}</x-filament::tabs.item>
    @endforeach
</x-filament::tabs>
