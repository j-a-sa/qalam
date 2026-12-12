<x-filament-panels::page>
    <x-filament::section>
        <x-slot name="heading">{{ __('hello-qalam::messages.log') }} ({{ $total }})</x-slot>
        <ul style="margin:0;padding-inline-start:1.2rem">
            @forelse ($greetings as $greeting)
                <li>{{ $greeting->title }} — <span style="opacity:.6">{{ qalam_admin_date($greeting->created_at) }}</span></li>
            @empty
                <li>{{ __('hello-qalam::messages.empty') }}</li>
            @endforelse
        </ul>
    </x-filament::section>
</x-filament-panels::page>
