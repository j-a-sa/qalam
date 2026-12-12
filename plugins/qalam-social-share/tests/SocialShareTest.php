<?php

use App\Core\Settings\Settings;
use App\Models\Post;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-social-share'))->toBe([]);
});

it('adds share links for posts but not pages by default', function () {
    app(Settings::class)->set('plugin.qalam-social-share', ['networks' => 'whatsapp, x, bogus, copy', 'x_via' => '@qalamcms']);
    $post = Post::factory()->published()->create(['title' => 'مقال & تجربة']);

    $html = $this->get('/blog/'.$post->slug)->assertOk()->getContent();
    $url = url('/blog/'.rawurlencode($post->slug));

    expect($html)->toContain('https://wa.me/?text='.e(rawurlencode('مقال & تجربة '.$url)))
        ->toContain('via=qalamcms')
        ->toContain('data-qss-copy')
        ->not->toContain('facebook.com/sharer');

    $page = Post::factory()->page()->published()->create();
    $this->get('/'.$page->slug)->assertDontSee('class="qss', false);
});

it('supports a floating bar', function () {
    app(Settings::class)->set('plugin.qalam-social-share', ['position' => 'floating']);
    $post = Post::factory()->published()->create();

    $this->get('/blog/'.$post->slug)->assertSee('qss--floating', false);
});
