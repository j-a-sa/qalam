<?php

use App\Core\Ai\Connection;
use App\Core\Settings\Settings;
use App\Filament\Pages\SiteSettings;
use App\Models\User;
use App\Plugins\Hooks;
use Livewire\Livewire;

it('keeps one encrypted Anthropic key for the site, set under Settings > AI', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    Hooks::filter('ai.in_use', fn () => true);

    Livewire::test(SiteSettings::class)->fillForm(['ai_key' => 'sk-ant-test-1'])->call('save')->assertHasNoFormErrors();
    expect(Connection::key())->toBe('sk-ant-test-1')
        ->and(app(Settings::class)->get('ai.api_key'))->toStartWith('enc:')->not->toContain('sk-ant-test-1');

    Livewire::test(SiteSettings::class)->assertSet('data.ai_key', null)->fillForm(['ai_key' => ''])->call('save');
    expect(Connection::key())->toBe('sk-ant-test-1');
});
