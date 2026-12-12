<?php

use App\Plugins\SafeMode;
use Tests\Support\PluginFixture;

beforeEach(function () {
    app(SafeMode::class)->clear();
});

afterEach(function () {
    PluginFixture::cleanup();
    app(SafeMode::class)->clear();
});

it('lets a console update clear the web opcache with a one-time token only', function () {
    $path = App\Updater\WebOpcache::tokenPath();
    Illuminate\Support\Facades\File::ensureDirectoryExists(dirname($path));
    file_put_contents($path, str_repeat('a', 48));

    $this->post('/qalam/opcache-reset', ['token' => str_repeat('b', 48)])->assertNotFound();
    expect(is_file($path))->toBeTrue();
    $this->post('/qalam/opcache-reset', ['token' => str_repeat('a', 48)])->assertNoContent();
    expect(is_file($path))->toBeFalse();
    $this->post('/qalam/opcache-reset', ['token' => str_repeat('a', 48)])->assertNotFound();

    Illuminate\Support\Facades\Http::fake([url('/qalam/opcache-reset') => Illuminate\Support\Facades\Http::response(null, 204)]);
    App\Updater\WebOpcache::resetFromConsole();
    Illuminate\Support\Facades\Http::assertSent(fn ($request) => $request->url() === url('/qalam/opcache-reset') && strlen((string) $request['token']) === 48);
    expect(is_file($path))->toBeFalse();
});
