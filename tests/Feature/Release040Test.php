<?php

use App\Models\Post;
use App\Plugins\PluginManager;
use App\Plugins\SafeMode;

beforeEach(function () {
    app(SafeMode::class)->clear();
});

afterEach(function () {
    app(SafeMode::class)->clear();
});

it('ships social sharing as a built-in module that cannot be removed separately', function () {
    $plugins = app(PluginManager::class);

    expect(PluginManager::isCoreModule('qalam-social-share'))->toBeTrue()
        ->and($plugins->manifest('qalam-social-share')?->version())->toMatch('/^\d+\.\d+\.\d+$/')
        ->and(fn () => $plugins->uninstall('qalam-social-share'))->toThrow(RuntimeException::class);

    expect($plugins->activate('qalam-social-share'))->toBe([]);
    $post = Post::factory()->published()->create();

    $this->get('/blog/'.rawurlencode($post->slug))->assertOk()->assertSee('https://wa.me/?text=', false);
});
