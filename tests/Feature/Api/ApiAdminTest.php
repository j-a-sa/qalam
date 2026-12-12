<?php

use App\Filament\Pages\Api\ApiSettings;
use App\Filament\Pages\Api\ApiTokens;
use App\Filament\Pages\Api\ApiWebhooks;
use App\Models\User;
use App\Models\Webhook;
use Laravel\Sanctum\PersonalAccessToken;
use Livewire\Livewire;

it('shows every API page to administrators', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    $this->get(ApiSettings::getUrl())->assertOk()->assertSee(__('api.admin.settings.title'));
    $this->get(ApiTokens::getUrl())->assertOk();
    $this->get(ApiWebhooks::getUrl())->assertOk();
});

it('shows authors only their tokens page', function () {
    $author = User::factory()->role('author')->create();

    $this->actingAs($author)->get(ApiTokens::getUrl())->assertOk();
    $this->actingAs($author)->get(ApiSettings::getUrl())->assertForbidden();
    $this->actingAs($author)->get(ApiWebhooks::getUrl())->assertForbidden();
});

it('creates a token once, shows it, and lets its owner revoke it', function () {
    $author = User::factory()->role('author')->create();
    $this->actingAs($author);

    $page = Livewire::test(ApiTokens::class)
        ->callAction('create', ['name' => 'Mobile app', 'abilities' => ['content:read'], 'expires_at' => now()->addMonth()->toDateString(), 'current_password' => 'password'])
        ->assertHasNoActionErrors();

    $token = PersonalAccessToken::query()->sole();
    expect($token->name)->toBe('Mobile app')
        ->and($token->abilities)->toBe(['content:read'])
        ->and($token->expires_at)->not->toBeNull()
        ->and($page->get('plainTextToken'))->toStartWith($token->id.'|qalam_');

    $page->call('dismissToken')->assertSet('plainTextToken', null);
    Livewire::test(ApiTokens::class)->callTableAction('revoke', $token);
    expect(PersonalAccessToken::query()->count())->toBe(0);
});

it('saves API settings with clean origins', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(ApiSettings::class)
        ->fillForm(['cors_origins' => "https://a.example.org/path\nnope\n*", 'rate_ip' => 30, 'headless' => true])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(qalam_setting('api.cors_origins'))->toBe("https://a.example.org\n*")
        ->and(qalam_setting('api.rate_ip'))->toBe(30)
        ->and(qalam_setting('api.headless'))->toBeTrue();
});

it('creates webhooks with a generated secret and rejects private addresses', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(ApiWebhooks::class)
        ->callAction('create', ['name' => 'Local', 'url' => 'http://127.0.0.1/hook', 'events' => ['post.published'], 'active' => true])
        ->assertHasActionErrors(['url']);

    Livewire::test(ApiWebhooks::class)
        ->callAction('create', ['name' => 'Zapier', 'url' => 'https://93.184.215.14/hook', 'events' => ['post.published'], 'active' => true])
        ->assertHasNoActionErrors();

    $webhook = Webhook::query()->sole();
    expect($webhook->events)->toBe(['post.published'])->and((string) $webhook->secret)->toStartWith('whsec_');
});

it('asks for the password again before creating an API token', function () {
    $this->actingAs(User::factory()->role('author')->create());

    Livewire::test(ApiTokens::class)
        ->callAction('create', ['name' => 'No password', 'abilities' => ['content:read']])
        ->assertHasActionErrors(['current_password' => 'required']);
    Livewire::test(ApiTokens::class)
        ->callAction('create', ['name' => 'Wrong', 'abilities' => ['content:read'], 'current_password' => 'not-my-password'])
        ->assertHasActionErrors(['current_password']);
    Livewire::test(ApiTokens::class)->call('createToken', ['name' => 'Direct call', 'abilities' => ['content:read']])->assertForbidden();

    expect(PersonalAccessToken::query()->count())->toBe(0);

    Livewire::test(ApiTokens::class)
        ->callAction('create', ['name' => 'Right', 'abilities' => ['content:read'], 'current_password' => 'password'])
        ->assertHasNoActionErrors();
    Livewire::test(ApiTokens::class)
        ->callAction('create', ['name' => 'Within 15 minutes', 'abilities' => ['content:read']])
        ->assertHasNoActionErrors();

    expect(PersonalAccessToken::query()->pluck('name')->all())->toBe(['Right', 'Within 15 minutes']);
});
