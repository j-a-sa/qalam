<?php

use App\Filament\Pages\Marketplace;
use App\Filament\Resources\Media\Pages\CreateMedia;
use App\Models\User;
use App\Plugins\SafeMode;
use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

/*
 * Fixes from security audit run 3 (core 0.2.13).
 */

it('pins generated links to the site address once installed', function () {
    config(['app.url' => 'https://site.test', 'qalam.force_installed' => true]);

    try {
        expect(AppServiceProvider::pinRootUrl())->toBeTrue()
            ->and(url('/members/reset/abc'))->toBe('https://site.test/members/reset/abc');
    } finally {
        URL::forceRootUrl(null);
    }
});

it('does not pin links before the site is installed', function () {
    config(['app.url' => 'https://site.test', 'qalam.force_installed' => false, 'qalam.installed_marker' => storage_path('app/qalam/missing-marker.json')]);

    expect(AppServiceProvider::pinRootUrl())->toBeFalse();
});

it('never blames a plugin for a memory or time limit', function () {
    expect(SafeMode::isResourceLimit('Allowed memory size of 134217728 bytes exhausted (tried to allocate 20480 bytes)'))->toBeTrue()
        ->and(SafeMode::isResourceLimit('Maximum execution time of 30 seconds exceeded'))->toBeTrue()
        ->and(SafeMode::isResourceLimit('Call to undefined function foo()'))->toBeFalse();
});

it('never blames a plugin for a missing core class', function () {
    $safeMode = app(SafeMode::class);
    $safeMode->clear();

    expect($safeMode->run('qalam-seo', function () {
        throw new Error('Class "App\\Core\\Translation\\OverrideLoader" not found');
    }))->toBeFalse()
        ->and($safeMode->pending())->toBe([])
        ->and(SafeMode::isCoreFault('Class "QalamSeo\\Missing" not found'))->toBeFalse()
        ->and(SafeMode::isCoreFault('Interface "App\\Contracts\\Thing" not found'))->toBeTrue();

    $safeMode->run('qalam-seo', fn () => throw new Error('Class "QalamSeo\\Missing" not found'));
    expect($safeMode->pending())->toHaveKey('qalam-seo');
    $safeMode->clear();
});

it('shows only well-formed marketplace entries', function () {
    expect(Marketplace::wellFormed(['type' => 'plugin', 'slug' => 'qalam-seo']))->toBeTrue()
        ->and(Marketplace::wellFormed(['type' => 'plugin', 'slug' => "x'),alert(1),('"]))->toBeFalse()
        ->and(Marketplace::wellFormed(['type' => 'widget', 'slug' => 'qalam-seo']))->toBeFalse()
        ->and(Marketplace::wellFormed('qalam-seo'))->toBeFalse();
});

it('refuses a media path that was not uploaded in this form', function () {
    Storage::fake('uploads');
    Storage::disk('uploads')->put('victim.txt', 'keep me');
    $this->actingAs(User::factory()->role('author')->create());

    Livewire::test(CreateMedia::class)
        ->set('data.path', ['x' => 'victim.txt'])
        ->call('create')
        ->assertHasFormErrors(['path']);

    expect(Storage::disk('uploads')->exists('victim.txt'))->toBeTrue();
});
