<?php

use App\Core\Translation\Overrides;
use App\Filament\Pages\MaintenanceTools\Translations;
use App\Models\User;
use App\Plugins\PluginManager;
use Livewire\Livewire;

beforeEach(fn () => Overrides::forget());

it('lays the owner\'s text overrides over core and plugin language files', function () {
    expect(app(PluginManager::class)->activate('qalam-seo'))->toBe([]);
    $plugin = collect(Overrides::catalog('ar'))->keys()->first(fn ($k) => str_starts_with($k, 'qalam-seo::'));
    expect(Overrides::catalog('ar'))->toHaveKey('tools.system.title')->and($plugin)->not->toBeNull();

    Overrides::set('ar', 'tools.system.title', 'معلومات الخادم <script>x</script><b>!</b>');
    Overrides::set('ar', $plugin, 'نص مخصص للإضافة');
    Overrides::set('en', 'tools.system.title', 'Server details');

    app()->setLocale('ar');
    expect(__('tools.system.title'))->toBe('معلومات الخادم x<b>!</b>')
        ->and(__($plugin))->toBe('نص مخصص للإضافة')
        ->and(__('tools.translations.title'))->toBe('نصوص الواجهة');
    app()->setLocale('en');
    expect(__('tools.system.title'))->toBe('Server details');

    Overrides::set('ar', 'tools.system.title', null);
    app()->setLocale('ar');
    expect(__('tools.system.title'))->not->toBe('معلومات الخادم x<b>!</b>');
});

it('lets super admins search, change and restore texts from the tools page', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    app()->setLocale('ar');
    $original = __('tools.system.title');

    Livewire::test(Translations::class)
        ->set('locale', 'ar')
        ->set('search', 'tools.system.title')
        ->assertSee('tools.system.title')
        ->set('edits.'.md5('tools.system.title'), 'حالة النظام')
        ->call('save', 'tools.system.title')
        ->assertNotified(__('tools.translations.saved'));

    Overrides::forget();
    app('translator')->setLoaded([]);
    expect(__('tools.system.title'))->toBe('حالة النظام');

    Livewire::test(Translations::class)->set('locale', 'ar')->set('changedOnly', true)->assertSee('حالة النظام')
        ->call('restore', 'tools.system.title');
    Overrides::forget();
    app('translator')->setLoaded([]);
    expect(__('tools.system.title'))->toBe($original);

    Livewire::test(Translations::class)->call('save', 'not.a.real.key')->assertStatus(404);

    $this->actingAs(User::factory()->role('author')->create());
    expect(Translations::canAccess())->toBeFalse();
});
