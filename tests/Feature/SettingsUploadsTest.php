<?php

use App\Core\Settings\Settings;
use App\Filament\Pages\SiteSettings;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

it('saves site settings again when a logo and icon are already uploaded', function () {
    Storage::fake('uploads');
    Storage::disk('uploads')->put('branding/logo.png', 'png');
    Storage::disk('uploads')->put('branding/icon.png', 'png');
    app(Settings::class)->setMany(['general.logo' => 'branding/logo.png', 'general.favicon' => 'branding/icon.png']);
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(SiteSettings::class)
        ->fillForm(['general' => ['tagline' => 'New tagline']])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(Settings::class)->get('general.tagline'))->toBe('New tagline')
        ->and(app(Settings::class)->get('general.logo'))->toBe('branding/logo.png');
});

it('still refuses a file path from outside the field folder', function () {
    Storage::fake('uploads');
    Storage::disk('uploads')->put('private/someone-else.pdf', 'x');
    Storage::disk('uploads')->put('branding/../private/someone-else.pdf', 'x');
    $this->actingAs(User::factory()->role('admin')->create());

    foreach (['private/someone-else.pdf', 'branding/../private/someone-else.pdf', 'branding/missing.png'] as $path) {
        Livewire::test(SiteSettings::class)
            ->set('data.general.logo', [(string) \Illuminate\Support\Str::uuid() => $path])
            ->call('save')
            ->assertHasFormErrors(['general.logo']);
    }
});
