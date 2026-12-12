<?php

use App\Core\Settings\Settings;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use QalamSmtp\Filament\SmtpPage;
use QalamSmtp\Models\LogEntry;
use QalamSmtp\Models\OAuthAccount;
use QalamSmtp\OAuth;
use QalamSmtp\OAuthException;
use QalamSmtp\OAuthTransport;
use Symfony\Component\Mailer\Transport\Smtp\Auth\XOAuth2Authenticator;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    config(['mail.default' => 'array']);
    expect(app(PluginManager::class)->activate('qalam-smtp'))->toBe([]);
    Http::preventStrayRequests();
});

function smtpConnect(array $data): array
{
    $component = Livewire::test(SmtpPage::class)->callAction('connect', $data)->assertHasNoActionErrors();
    $url = (string) $component->effects['redirect'];
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    return [$url, $query];
}

function smtpAccount(string $provider = 'google', array $attributes = []): OAuthAccount
{
    $account = OAuthAccount::query()->create($attributes + [
        'provider' => $provider,
        'email' => 'owner@example.com',
        'client_id' => 'client-123',
        'client_secret' => 'secret-456',
        'tenant' => $provider === 'microsoft' ? 'common' : null,
        'refresh_token' => 'refresh-old',
        'connected_at' => now(),
    ]);
    OAuth::use($account);

    return $account;
}

it('offers the OAuth presets', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(SmtpPage::class)
        ->callAction('preset', ['preset' => 'outlook_oauth'])
        ->assertNotified();

    $mail = app(Settings::class)->group('mail');

    expect($mail['host'])->toBe('smtp.office365.com')
        ->and((int) $mail['port'])->toBe(587)
        ->and($mail['encryption'])->toBe('tls')
        ->and(OAuth::active())->toBeFalse();
});

it('sends the admin to Google with a signed state', function () {
    $user = User::factory()->role('admin')->create();
    $this->actingAs($user);

    [$url, $query] = smtpConnect(['provider' => 'google', 'email' => 'owner@gmail.com', 'client_id' => 'abc.apps.googleusercontent.com', 'client_secret' => 'shh']);
    $flow = session(OAuth::SESSION);

    expect($url)->toStartWith('https://accounts.google.com/o/oauth2/v2/auth?')
        ->and($query['client_id'])->toBe('abc.apps.googleusercontent.com')
        ->and($query['redirect_uri'])->toBe(OAuth::redirectUri())
        ->and($query['redirect_uri'])->toEndWith('/admin/qalam-smtp/oauth')
        ->and($query['scope'])->toBe('https://mail.google.com/')
        ->and($query['access_type'])->toBe('offline')
        ->and($query['prompt'])->toBe('consent')
        ->and($query['login_hint'])->toBe('owner@gmail.com')
        ->and($query['code_challenge_method'])->toBe('S256')
        ->and($query['code_challenge'])->toBe(rtrim(strtr(base64_encode(hash('sha256', $flow['verifier'], true)), '+/', '-_'), '='))
        ->and($query['state'])->toBe(OAuth::state($flow['nonce'], $user->id, 'google'))
        ->and($query['state'])->not->toBe(OAuth::state($flow['nonce'], $user->id + 1, 'google'))
        ->and($flow['client_secret'])->not->toBe('shh')
        ->and(Crypt::decryptString($flow['client_secret']))->toBe('shh')
        ->and(OAuthAccount::query()->count())->toBe(0);
});

it('sends the admin to the Microsoft tenant with the SMTP scope', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    [$url, $query] = smtpConnect(['provider' => 'microsoft', 'email' => 'owner@contoso.com', 'client_id' => 'app-guid', 'client_secret' => 'shh', 'tenant' => 'contoso.onmicrosoft.com']);

    expect($url)->toStartWith('https://login.microsoftonline.com/contoso.onmicrosoft.com/oauth2/v2.0/authorize?')
        ->and($query['scope'])->toBe('https://outlook.office.com/SMTP.Send offline_access')
        ->and($query['response_mode'])->toBe('query')
        ->and($query['redirect_uri'])->toBe(OAuth::redirectUri());
});

it('shows the redirect URI to register', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    $this->get(SmtpPage::getUrl())->assertOk()->assertSee(OAuth::redirectUri());
});

it('rejects a callback with a bad state', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    Http::fake();
    smtpConnect(['provider' => 'google', 'email' => 'owner@gmail.com', 'client_id' => 'abc', 'client_secret' => 'shh']);

    $this->get(OAuth::redirectUri().'?'.http_build_query(['state' => 'forged.state', 'code' => 'code-1']))
        ->assertRedirect(SmtpPage::getUrl());

    Http::assertNothingSent();
    expect(OAuthAccount::query()->count())->toBe(0)
        ->and(session(OAuth::SESSION))->toBeNull();
});

it('rejects a state started by another admin', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    Http::fake();
    [, $query] = smtpConnect(['provider' => 'google', 'email' => 'owner@gmail.com', 'client_id' => 'abc', 'client_secret' => 'shh']);

    $this->actingAs(User::factory()->role('admin')->create())
        ->get(OAuth::redirectUri().'?'.http_build_query(['state' => $query['state'], 'code' => 'code-1']))
        ->assertRedirect(SmtpPage::getUrl());

    Http::assertNothingSent();
    expect(OAuthAccount::query()->count())->toBe(0);
});

it('keeps the callback for administrators', function () {
    $this->actingAs(User::factory()->role('editor')->create());

    $this->get(OAuth::redirectUri().'?state=x&code=y')->assertForbidden();
});

it('stores the refresh token encrypted after the callback', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    Http::fake(['oauth2.googleapis.com/token' => Http::response(['access_token' => 'access-1', 'refresh_token' => 'refresh-1', 'expires_in' => 3599, 'token_type' => 'Bearer'])]);
    [, $query] = smtpConnect(['provider' => 'google', 'email' => 'owner@gmail.com', 'client_id' => 'abc', 'client_secret' => 'shh']);
    $verifier = session(OAuth::SESSION)['verifier'];

    $this->get(OAuth::redirectUri().'?'.http_build_query(['state' => $query['state'], 'code' => 'code-1', 'scope' => 'https://mail.google.com/']))
        ->assertRedirect(SmtpPage::getUrl());

    Http::assertSent(fn (Request $request) => $request->url() === 'https://oauth2.googleapis.com/token'
        && $request['grant_type'] === 'authorization_code'
        && $request['code'] === 'code-1'
        && $request['code_verifier'] === $verifier
        && $request['client_secret'] === 'shh'
        && $request['redirect_uri'] === OAuth::redirectUri());

    $raw = DB::table('qalam_smtp_oauth')->first();
    $mail = app(Settings::class)->group('mail');

    expect($raw->refresh_token)->not->toContain('refresh-1')
        ->and(Crypt::decryptString($raw->refresh_token))->toBe('refresh-1')
        ->and($raw->client_secret)->not->toContain('shh')
        ->and(OAuthAccount::current()->email)->toBe('owner@gmail.com')
        ->and($mail['host'])->toBe('smtp.gmail.com')
        ->and((int) $mail['port'])->toBe(587)
        ->and($mail['username'])->toBe('owner@gmail.com')
        ->and(OAuth::active())->toBeTrue()
        ->and(OAuth::accessToken())->toBe('access-1');

    Http::assertSentCount(1);
});

it('refreshes the access token and caches it until shortly before it expires', function () {
    smtpAccount('google');
    Http::fake(['oauth2.googleapis.com/token' => Http::sequence()
        ->push(['access_token' => 'access-a', 'expires_in' => 3600])
        ->push(['access_token' => 'access-b', 'expires_in' => 3600])]);

    expect(OAuth::accessToken())->toBe('access-a')
        ->and(OAuth::accessToken())->toBe('access-a');
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => $request['grant_type'] === 'refresh_token'
        && $request['refresh_token'] === 'refresh-old'
        && $request['client_id'] === 'client-123'
        && $request['client_secret'] === 'secret-456');

    $this->travel(3200)->seconds();
    expect(OAuth::accessToken())->toBe('access-a');

    $this->travel(200)->seconds();
    expect(OAuth::accessToken())->toBe('access-b');
    Http::assertSentCount(2);
});

it('keeps the rotated Microsoft refresh token', function () {
    smtpAccount('microsoft', ['tenant' => 'contoso.onmicrosoft.com']);
    Http::fake(['login.microsoftonline.com/contoso.onmicrosoft.com/oauth2/v2.0/token' => Http::response(['access_token' => 'access-m', 'refresh_token' => 'refresh-new', 'expires_in' => 3600])]);

    expect(OAuth::accessToken())->toBe('access-m')
        ->and(OAuthAccount::current()->refresh_token)->toBe('refresh-new');

    Http::assertSent(fn (Request $request) => $request['scope'] === 'https://outlook.office.com/SMTP.Send offline_access');
});

it('configures the mailer for XOAUTH2 over STARTTLS', function (string $provider, string $host) {
    smtpAccount($provider, ['email' => 'sender@example.com']);
    OAuth::apply();
    Mail::forgetMailers();

    $transport = Mail::mailer()->getSymfonyTransport();
    $authenticators = (new ReflectionProperty(EsmtpTransport::class, 'authenticators'))->getValue($transport);

    expect(config('mail.default'))->toBe(OAuthTransport::NAME)
        ->and($transport)->toBeInstanceOf(OAuthTransport::class)
        ->and($transport->getStream()->getHost())->toBe($host)
        ->and($transport->getStream()->getPort())->toBe(587)
        ->and($transport->getStream()->isTLS())->toBeFalse()
        ->and($transport->isAutoTls())->toBeTrue()
        ->and($transport->isTlsRequired())->toBeTrue()
        ->and($transport->getUsername())->toBe('sender@example.com')
        ->and($authenticators)->toHaveCount(1)
        ->and($authenticators[0])->toBeInstanceOf(XOAuth2Authenticator::class);
})->with([
    'Google' => ['google', 'smtp.gmail.com'],
    'Microsoft' => ['microsoft', 'smtp.office365.com'],
]);

it('stays off when the mail settings point elsewhere', function () {
    smtpAccount('google');
    app(Settings::class)->set('mail.host', 'smtp.zoho.com');

    expect(OAuth::active())->toBeFalse();

    app(Settings::class)->setMany(['mail.host' => 'smtp.gmail.com', 'mail.mailer' => 'log']);

    expect(OAuth::active())->toBeFalse();
});

it('shows a failed refresh in the email log and on the page', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    smtpAccount('google');
    OAuth::apply();
    Mail::forgetMailers();
    Http::fake(['oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant', 'error_description' => 'Token has been expired or revoked.'], 400)]);

    Livewire::test(SmtpPage::class)
        ->callAction('test', ['to' => 'someone@example.com'])
        ->assertNotified(__('qalam-smtp::messages.test_failed'));

    $message = __('qalam-smtp::messages.oauth_revoked', ['provider' => 'Google']);
    $entry = LogEntry::query()->where('to', 'someone@example.com')->firstOrFail();

    expect($entry->status)->toBe(LogEntry::FAILED)
        ->and($entry->error)->toBe($message)
        ->and(OAuthAccount::current()->error)->toBe($message);

    Livewire::test(SmtpPage::class)->assertSee($message);
    Http::assertSentCount(1);
});

it('reports other refresh failures with the reason', function () {
    smtpAccount('google');
    Http::fake(['oauth2.googleapis.com/token' => Http::sequence()
        ->push('oops', 500)
        ->push(['access_token' => 'access-ok', 'expires_in' => 3600])]);

    expect(fn () => OAuth::accessToken())->toThrow(OAuthException::class, __('qalam-smtp::messages.oauth_refresh_failed', ['provider' => 'Google', 'reason' => 'http_500']))
        ->and(OAuthAccount::current()->error)->toContain('http_500');

    expect(OAuth::accessToken())->toBe('access-ok')
        ->and(OAuthAccount::current()->error)->toBeNull();
});

it('caches the access token encrypted', function () {
    $account = smtpAccount('google');
    Http::fake(['oauth2.googleapis.com/token' => Http::response(['access_token' => 'access-secret', 'expires_in' => 3600])]);

    OAuth::accessToken();

    $cached = Cache::get('qalam-smtp.oauth.token.'.$account->id.'.'.$account->connected_at->timestamp);

    expect($cached)->toBeString()->not->toContain('access-secret')
        ->and(Crypt::decryptString($cached))->toBe('access-secret');
});

it('disconnects the mailbox', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    smtpAccount('google');

    Livewire::test(SmtpPage::class)
        ->callAction('disconnect')
        ->assertNotified();

    expect(OAuthAccount::query()->count())->toBe(0)
        ->and(OAuth::active())->toBeFalse()
        ->and(fn () => OAuth::accessToken())->toThrow(OAuthException::class);
});
