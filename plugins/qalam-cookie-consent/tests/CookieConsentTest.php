<?php

use App\Core\Settings\Settings;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-cookie-consent'))->toBe([]);
});

it('adds the consent API to the head and the banner to every page', function () {
    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toContain('window.qalamConsent=')
        ->toContain('id="qalam-consent"')
        ->toContain('data-qcc="all"')
        ->toContain('data-qcc="none"')
        ->toContain('data-qcc-cat="analytics"')
        ->toContain('data-qalam-consent-open');

    expect(strpos($html, 'window.qalamConsent='))->toBeLessThan(strpos($html, '</head>'));
});

it('follows the settings', function () {
    app(Settings::class)->set('plugin.qalam-cookie-consent', ['marketing' => false, 'reject_button' => false, 'layout' => 'box', 'privacy_url' => '/privacy', 'version' => 3]);

    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toContain('qcc-box')
        ->toContain('href="/privacy"')
        ->toContain('c.v!==3')
        ->not->toContain('data-qcc-cat="marketing"')
        ->not->toContain('data-qcc="none"');
});

function qccHas(string $bootstrap, ?array $state, string $category): ?bool
{
    $node = (new Symfony\Component\Process\ExecutableFinder)->find('node');

    if (! $node) {
        return null;
    }

    $js = preg_replace('~</?script[^>]*>~', '', $bootstrap);
    $cookie = $state === null ? '' : 'qalam_consent='.rawurlencode(json_encode($state));
    $script = 'var window={},document={cookie:'.json_encode($cookie).',addEventListener:function(){}};'.$js.'process.stdout.write(String(window.qalamConsent.has('.json_encode($category).')));';
    $file = tempnam(sys_get_temp_dir(), 'qcc').'.js';
    file_put_contents($file, $script);
    $process = new Symfony\Component\Process\Process([$node, $file]);
    $process->run();
    @unlink($file);
    $out = trim($process->getOutput());

    if (! in_array($out, ['true', 'false'], true)) {
        throw new RuntimeException('node failed: '.$process->getErrorOutput().$out);
    }

    return $out === 'true';
}

it('lets "Accept all" grant categories the banner does not offer', function () {
    app(Settings::class)->set('plugin.qalam-cookie-consent', ['marketing' => false]);

    $html = $this->get('/')->assertOk()->getContent();
    expect($html)->toContain('known = ["analytics","marketing"]')
        ->toContain('all: !!all')
        ->toContain('window.qalamConsent.has(old.getAttribute');

    $bootstrap = app(PluginManager::class)->instance('qalam-cookie-consent')->bootstrap();

    if (qccHas($bootstrap, null, 'marketing') === null) {
        $this->markTestSkipped('node is not available');
    }

    expect(qccHas($bootstrap, ['necessary' => true, 'all' => true, 'analytics' => true, 'marketing' => true, 'v' => 1], 'marketing'))->toBeTrue()
        // consent stored by the previous version: everything offered was accepted.
        ->and(qccHas($bootstrap, ['necessary' => true, 'analytics' => true, 'v' => 1], 'marketing'))->toBeTrue()
        ->and(qccHas($bootstrap, ['necessary' => true, 'analytics' => false, 'v' => 1], 'marketing'))->toBeFalse()
        ->and(qccHas($bootstrap, ['necessary' => true, 'all' => false, 'analytics' => false, 'marketing' => false, 'v' => 1], 'marketing'))->toBeFalse()
        ->and(qccHas($bootstrap, null, 'marketing'))->toBeFalse();
});

it('only links the privacy policy to a path or an http(s) URL', function () {
    expect(QalamCookieConsent\Plugin::safeLink('javascript://x%0aalert(1)'))->toBeNull()
        ->and(QalamCookieConsent\Plugin::safeLink('//evil.example'))->toBeNull()
        ->and(QalamCookieConsent\Plugin::safeLink('/privacy'))->toBe('/privacy')
        ->and(QalamCookieConsent\Plugin::safeLink('https://example.com/p'))->toBe('https://example.com/p');

    app(Settings::class)->set('plugin.qalam-cookie-consent', ['privacy_url' => 'javascript://x%0aalert(1)']);
    $this->get('/')->assertOk()->assertDontSee('javascript:', false);
});

function qccConsentMode(string $bootstrap, ?array $state, bool $choose = false): ?array
{
    $node = (new Symfony\Component\Process\ExecutableFinder)->find('node');

    if (! $node) {
        return null;
    }

    $js = preg_replace('~</?script[^>]*>~', '', $bootstrap);
    $cookie = $state === null ? '' : 'qalam_consent='.rawurlencode(json_encode($state));
    $after = $choose ? 'window.qalamConsent.state={necessary:true,analytics:true,marketing:false};handlers.forEach(function(h){h()});' : '';
    $script = 'var handlers=[],window={},document={cookie:'.json_encode($cookie).',addEventListener:function(n,h){if(n==="qalam:consent")handlers.push(h)}};'.$js.$after
        .'process.stdout.write(JSON.stringify(window.dataLayer.map(function(a){return Array.prototype.slice.call(a)})));';
    $file = tempnam(sys_get_temp_dir(), 'qcc').'.js';
    file_put_contents($file, $script);
    $process = new Symfony\Component\Process\Process([$node, $file]);
    $process->run();
    @unlink($file);

    return json_decode(trim($process->getOutput()), true);
}

it('sends Google Consent Mode v2 defaults and updates from the saved and new choices', function () {
    $bootstrap = app(PluginManager::class)->instance('qalam-cookie-consent')->bootstrap();
    expect($bootstrap)->toContain('"consent","default"');

    $fresh = qccConsentMode($bootstrap, null);

    if ($fresh === null) {
        $this->markTestSkipped('node is not available');
    }

    expect($fresh)->toHaveCount(1)
        ->and($fresh[0][0])->toBe('consent')->and($fresh[0][1])->toBe('default')
        ->and($fresh[0][2])->toMatchArray(['analytics_storage' => 'denied', 'ad_storage' => 'denied', 'ad_user_data' => 'denied', 'ad_personalization' => 'denied']);

    $saved = qccConsentMode($bootstrap, ['necessary' => true, 'all' => true, 'v' => 1]);
    expect($saved[1])->toBe(['consent', 'update', ['analytics_storage' => 'granted', 'ad_storage' => 'granted', 'ad_user_data' => 'granted', 'ad_personalization' => 'granted']]);

    $chosen = qccConsentMode($bootstrap, null, true);
    expect($chosen)->toHaveCount(2)
        ->and($chosen[1])->toBe(['consent', 'update', ['analytics_storage' => 'granted', 'ad_storage' => 'denied', 'ad_user_data' => 'denied', 'ad_personalization' => 'denied']]);

    app(Settings::class)->set('plugin.qalam-cookie-consent', ['consent_mode' => false]);
    expect(app(PluginManager::class)->instance('qalam-cookie-consent')->bootstrap())->not->toContain('"consent","default"');
});

it('links the privacy page chosen in Settings when no link is set here', function () {
    $page = \App\Models\Post::factory()->page()->published()->create(['slug' => 'privacy-policy']);

    $this->get('/')->assertOk()->assertDontSee('/privacy-policy', false);

    app(Settings::class)->set('privacy.page_id', $page->id);
    $this->get('/')->assertOk()->assertSee('href="'.e(\App\Core\Content\PrivacyPage::url()).'">', false);

    app(Settings::class)->set('plugin.qalam-cookie-consent', ['privacy_url' => '/our-policy']);
    $this->get('/')->assertOk()->assertSee('href="/our-policy"', false);
});
