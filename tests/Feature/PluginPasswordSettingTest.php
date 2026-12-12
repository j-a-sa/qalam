<?php

use App\Core\Settings\Settings;
use App\Filament\Pages\Plugins\PluginSettings;
use App\Models\User;
use App\Plugins\PluginManager;
use App\Plugins\SafeMode;
use Illuminate\Support\Facades\Crypt;
use Livewire\Livewire;
use Tests\Support\PluginFixture;

beforeEach(function () {
    app(SafeMode::class)->clear();

    $this->slug = PluginFixture::make('', [], [
        'settings.json' => json_encode(['fields' => [
            ['key' => 'api_key', 'type' => 'password', 'label' => ['ar' => 'مفتاح API', 'en' => 'API key'], 'required' => true],
            ['key' => 'endpoint', 'type' => 'url', 'label' => 'Endpoint'],
        ]]),
    ]);

    $this->plugins = app(PluginManager::class);
    $this->plugins->refresh();
    $this->plugins->activate($this->slug);
    $this->actingAs(User::factory()->role('admin')->create());
});

afterEach(function () {
    PluginFixture::cleanup();
    app(SafeMode::class)->clear();
});

function pluginSettingsPage(string $slug)
{
    return Livewire::withQueryParams(['plugin' => $slug])->test(PluginSettings::class);
}

function storedPluginSettings(string $slug): array
{
    app(Settings::class)->flush();

    return app(Settings::class)->get('plugin.'.$slug, []);
}

it('stores a password setting encrypted and reads it back decrypted', function () {
    pluginSettingsPage($this->slug)
        ->fillForm(['api_key' => 'sk-secret-123', 'endpoint' => 'https://api.example.com'])
        ->call('save')
        ->assertHasNoFormErrors();

    $stored = storedPluginSettings($this->slug);

    expect($stored['api_key'])->toStartWith('enc:')->not->toContain('sk-secret-123')
        ->and(Crypt::decryptString(substr($stored['api_key'], 4)))->toBe('sk-secret-123')
        ->and($stored['endpoint'])->toBe('https://api.example.com')
        ->and($this->plugins->instance($this->slug)->setting('api_key'))->toBe('sk-secret-123');
});

it('never fills the saved password back into the form and keeps it when left blank', function () {
    app(Settings::class)->set('plugin.'.$this->slug, ['api_key' => 'enc:'.Crypt::encryptString('sk-old'), 'endpoint' => null]);

    $page = pluginSettingsPage($this->slug)
        ->assertSet('data.api_key', null)
        ->assertSee(__('plugins.password_saved'))
        ->assertDontSee('sk-old');

    expect($page->html())->not->toContain(substr(storedPluginSettings($this->slug)['api_key'], 4));

    // Blank keeps the stored secret, even though the field is required.
    $page->fillForm(['api_key' => '', 'endpoint' => 'https://new.example.com'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($this->plugins->instance($this->slug)->setting('api_key'))->toBe('sk-old')
        ->and(storedPluginSettings($this->slug)['endpoint'])->toBe('https://new.example.com');

    // A new value replaces it.
    pluginSettingsPage($this->slug)->fillForm(['api_key' => 'sk-new'])->call('save');
    expect($this->plugins->instance($this->slug)->setting('api_key'))->toBe('sk-new');
});

it('requires the password when none is saved yet', function () {
    pluginSettingsPage($this->slug)
        ->assertDontSee(__('plugins.password_saved'))
        ->fillForm(['api_key' => ''])
        ->call('save')
        ->assertHasFormErrors(['api_key' => 'required']);
});

it('encrypts a legacy plaintext secret on save even when the field is left blank', function () {
    app(Settings::class)->set('plugin.'.$this->slug, ['api_key' => 'plain-legacy', 'endpoint' => null]);

    pluginSettingsPage($this->slug)
        ->assertSee(__('plugins.password_saved'))
        ->assertDontSee('plain-legacy')
        ->fillForm(['api_key' => '', 'endpoint' => 'https://x.example.com'])
        ->call('save')
        ->assertHasNoFormErrors();

    $stored = storedPluginSettings($this->slug);

    expect($stored['api_key'])->toStartWith('enc:')->not->toContain('plain-legacy')
        ->and(Crypt::decryptString(substr($stored['api_key'], 4)))->toBe('plain-legacy')
        ->and($this->plugins->instance($this->slug)->setting('api_key'))->toBe('plain-legacy');
});

it('asks for an undecryptable secret to be entered again instead of showing it as saved', function () {
    Illuminate\Support\Facades\Log::spy();
    app(Settings::class)->set('plugin.'.$this->slug, ['api_key' => 'enc:garbage', 'endpoint' => null]);

    pluginSettingsPage($this->slug)
        ->assertSee(__('plugins.password_unreadable'))
        ->assertDontSee(__('plugins.password_saved'))
        // It no longer satisfies "required": a blank save is refused.
        ->fillForm(['api_key' => ''])
        ->call('save')
        ->assertHasFormErrors(['api_key' => 'required']);

    expect($this->plugins->instance($this->slug)->setting('api_key', 'fallback'))->toBe('fallback');

    Illuminate\Support\Facades\Log::shouldHaveReceived('warning')->withArgs(fn ($message) => str_contains($message, 'cannot be decrypted'))->atLeast()->once();

    pluginSettingsPage($this->slug)->fillForm(['api_key' => 'sk-reentered'])->call('save')->assertHasNoFormErrors();
    expect($this->plugins->instance($this->slug)->setting('api_key'))->toBe('sk-reentered');
});

it('passes legacy plain values through and falls back to the default on undecryptable ones', function () {
    $plugin = $this->plugins->instance($this->slug);

    app(Settings::class)->set('plugin.'.$this->slug, ['api_key' => 'plain-legacy', 'endpoint' => 'enc:not-a-password-field']);
    expect($plugin->setting('api_key'))->toBe('plain-legacy')
        ->and($plugin->setting('endpoint'))->toBe('enc:not-a-password-field');

    app(Settings::class)->set('plugin.'.$this->slug, ['api_key' => 'enc:garbage']);
    expect($plugin->setting('api_key', 'fallback'))->toBe('fallback');
});
