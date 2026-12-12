<?php

use App\Filament\Pages\Plugins\PluginSettings;
use App\Models\User;
use App\Plugins\PluginManager;
use Livewire\Livewire;

it('shows plugin setting fields marked "dir": "ltr" left to right', function () {
    expect(app(PluginManager::class)->activate('qalam-cookie-consent'))->toBe([]);
    $this->actingAs(User::factory()->role('admin')->create());

    $html = Livewire::withQueryParams(['plugin' => 'qalam-cookie-consent'])->test(PluginSettings::class)->html();

    expect(preg_match('/<input[^>]*dir="ltr"[^>]*data\.privacy_url|<input[^>]*data\.privacy_url[^>]*dir="ltr"/s', $html))->toBe(1)
        ->and(preg_match('/<textarea[^>]*data\.text_ar[^>]*dir="ltr"/s', $html))->toBe(0);
});
