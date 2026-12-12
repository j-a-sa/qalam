<?php

use App\Core\Settings\Settings;
use App\Models\Post;
use App\Models\User;
use App\Plugins\PluginManager;
use App\Plugins\SafeMode;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Support\PluginFixture;

afterEach(function () {
    PluginFixture::cleanup();
    app(SafeMode::class)->clear();
});

it('answers unknown API paths with a problem in the visitor language', function () {
    $this->getJson('/api/v1/nothing-here', ['Accept-Language' => 'ar'])
        ->assertNotFound()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertHeader('Content-Language', 'ar')
        ->assertJsonPath('title', 'غير موجود')
        ->assertJsonPath('instance', '/api/v1/nothing-here')
        ->assertJsonPath('type', 'tag:qalamcms.com,2026:problem:not_found');

    $this->getJson('/api/v1/nothing-here', ['Accept-Language' => 'en-US,en;q=0.9'])->assertJsonPath('title', 'Not found');
    $this->deleteJson('/api/v1/settings')->assertStatus(405)->assertJsonPath('code', 'method_not_allowed');
});

it('describes itself at the root and can be turned off', function () {
    $this->getJson('/api/v1')->assertOk()->assertJsonPath('data.version', 'v1');
    expect(collect($this->getJson('/api/v1')->json('data.routes'))->contains('GET /api/v1/posts/{id}'))->toBeTrue();

    app(Settings::class)->set('api.enabled', false);
    $this->getJson('/api/v1/posts')->assertNotFound()->assertJsonPath('code', 'api_disabled');
});

it('rejects expired and revoked tokens and records when a token was used', function () {
    $editor = User::factory()->role('editor')->create();
    $expired = $editor->createToken('old', ['content:read'], now()->subMinute());
    $live = $editor->createToken('live', ['content:read']);

    $this->withToken($expired->plainTextToken)->getJson('/api/v1/users/me')->assertUnauthorized();
    app('auth')->forgetGuards();
    $this->withToken($live->plainTextToken)->getJson('/api/v1/users/me')->assertOk();
    expect($live->accessToken->fresh()->last_used_at)->not->toBeNull();

    $live->accessToken->delete();
    app('auth')->forgetGuards();
    $this->withToken($live->plainTextToken)->getJson('/api/v1/users/me')->assertUnauthorized();
    app('auth')->forgetGuards();
    $this->withToken('qalam_not-a-real-token')->getJson('/api/v1/users/me')->assertUnauthorized();
});

it('rate limits visitors by address and tokens separately', function () {
    app(Settings::class)->setMany(['api.rate_ip' => 2, 'api.rate_token' => 3]);
    RateLimiter::clear('api-ip:127.0.0.1');

    $this->getJson('/api/v1/posts')->assertOk()->assertHeader('X-RateLimit-Limit', 2);
    $this->getJson('/api/v1/posts')->assertOk();
    $this->getJson('/api/v1/posts')->assertStatus(429)->assertJsonPath('code', 'too_many_requests')->assertHeader('Retry-After');

    $token = User::factory()->role('editor')->create()->createToken('t', ['content:read'])->plainTextToken;
    $this->withToken($token)->getJson('/api/v1/posts')->assertOk()->assertHeader('X-RateLimit-Limit', 3);
});

it('allows only the configured origins to call the API from a browser', function () {
    app(Settings::class)->set('api.cors_origins', "https://app.example.org\nnot a url");

    $this->getJson('/api/v1/posts', ['Origin' => 'https://app.example.org'])->assertHeader('Access-Control-Allow-Origin', 'https://app.example.org');
    expect($this->getJson('/api/v1/posts', ['Origin' => 'https://evil.example.net'])->headers->get('Access-Control-Allow-Origin'))->not->toBe('https://evil.example.net');
    $this->call('OPTIONS', '/api/v1/posts', [], [], [], ['HTTP_ORIGIN' => 'https://app.example.org', 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST'])
        ->assertNoContent()->assertHeader('Access-Control-Allow-Origin', 'https://app.example.org');
    $this->get('/', ['Origin' => 'https://app.example.org'])->assertHeaderMissing('Access-Control-Allow-Origin');
});

it('turns the public site off in headless mode but keeps the API and admin', function () {
    Post::factory()->published()->create(['slug' => 'kept']);
    app(Settings::class)->set('api.headless', true);

    $this->get('/')->assertNotFound()->assertSee(__('api.headless.closed', [], 'ar'));
    $this->getJson('/api/v1/posts/kept')->assertOk();
    $this->get('/admin/login')->assertOk();

    app(Settings::class)->set('api.frontend_url', 'https://front.example.org/');
    $this->get('/blog/kept?x=1')->assertRedirect('https://front.example.org/blog/kept?x=1');
});

it('keeps the generated API docs for administrators', function () {
    $this->get('/api/docs')->assertRedirect();
    $this->actingAs(User::factory()->role('editor')->create())->get('/api/docs')->assertForbidden();
    $admin = User::factory()->role('admin')->create();
    $this->actingAs($admin)->get('/api/docs')->assertOk()->assertSee('Qalam API');
    $this->actingAs($admin)->get('/api/docs.json')
        ->assertOk()
        ->assertJsonStructure(['paths' => ['/posts', '/posts/{id}', '/media']]);
});

it('mounts plugin endpoints under the plugin slug with the API middleware', function () {
    $slug = PluginFixture::make('', [], [
        'api.php' => <<<'PHP'
<?php
use Illuminate\Support\Facades\Route;
Route::get('hello', fn () => ['data' => ['hello' => 'world']])->name('hello');
Route::post('secure', fn () => ['data' => true])->middleware(['auth:sanctum', 'ability:content:write']);
PHP,
    ]);
    $plugins = app(PluginManager::class);
    $plugins->refresh();
    expect($plugins->activate($slug))->toBe([]);

    $this->getJson('/api/v1/plugins/'.$slug.'/hello')->assertOk()->assertJsonPath('data.hello', 'world');
    $this->postJson('/api/v1/plugins/'.$slug.'/secure')->assertUnauthorized()->assertJsonPath('code', 'unauthenticated');
    expect(route('api.plugins.'.$slug.'.hello', absolute: false))->toBe('/api/v1/plugins/'.$slug.'/hello');
});

it('reserves the api slug for pages', function () {
    $page = Post::factory()->page()->create(['title' => 'API', 'slug' => 'api']);

    expect($page->slug)->not->toBe('api');
});
