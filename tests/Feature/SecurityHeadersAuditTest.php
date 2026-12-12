<?php

use App\Core\Audit\Audit;
use App\Core\Security\Csp;
use App\Core\Security\CspReports;
use App\Core\Security\NightlyChecks;
use App\Core\Security\SecurityConfig;
use App\Filament\Pages\Security\SecuritySettings;
use App\Filament\Resources\AuditLog\Pages\ListAuditLog;
use App\Http\Middleware\SecurityHeaders;
use App\Models\ActivityLog;
use App\Models\Post;
use App\Models\User;
use App\Plugins\Hooks;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

afterEach(function () {
    File::delete(CspReports::path());
    Audit::reset();
});

function policyNonce(string $policy): string
{
    preg_match("/'nonce-([^']+)'/", $policy, $m);

    return $m[1] ?? '';
}

it('reports a nonce policy on the site by default, with every script carrying the nonce', function () {
    $response = $this->get('/')->assertOk()
        ->assertHeader('Content-Security-Policy', SecurityHeaders::BASELINE_CSP)
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Permissions-Policy', SecurityConfig::defaults()['permissions_policy']);

    $policy = (string) $response->headers->get('Content-Security-Policy-Report-Only');
    $nonce = policyNonce($policy);
    preg_match_all('/<script\b[^>]*>/i', (string) $response->getContent(), $scripts);

    expect($nonce)->not->toBe('')
        ->and($policy)->toContain("'strict-dynamic'", "object-src 'none'", "frame-ancestors 'self'", 'report-uri '.url(Csp::REPORT_PATH))
        ->and($scripts[0])->not->toBeEmpty();

    foreach ($scripts[0] as $tag) {
        expect($tag)->toContain('nonce="'.$nonce.'"');
    }

    expect(policyNonce((string) $this->get('/')->headers->get('Content-Security-Policy-Report-Only')))->toBe($nonce);
});

it('enforces the policy, adds the extra rules, and keeps the baseline for the dashboard', function () {
    SecurityConfig::save(['csp' => 'enforce', 'csp_extra' => "img-src 'self' data:;", 'frame' => 'DENY']);

    $response = $this->get('/')->assertOk()->assertHeaderMissing('Content-Security-Policy-Report-Only')->assertHeader('X-Frame-Options', 'DENY');
    expect($response->headers->get('Content-Security-Policy'))->toContain("'nonce-", "img-src 'self' data:", "frame-ancestors 'none'")
        ->not->toContain('report-uri');

    $this->actingAs(User::factory()->role('admin')->create())->get('/admin')->assertOk()
        ->assertHeader('Content-Security-Policy', SecurityHeaders::BASELINE_CSP)
        ->assertHeaderMissing('Content-Security-Policy-Report-Only');

    SecurityConfig::save(['csp' => 'off']);
    $this->get('/')->assertHeader('Content-Security-Policy', SecurityHeaders::BASELINE_CSP)->assertHeaderMissing('Content-Security-Policy-Report-Only');
});

it('sends HSTS on secure requests only, with the chosen options', function () {
    $this->get('https://localhost/')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    $this->get('http://localhost/')->assertHeaderMissing('Strict-Transport-Security');

    SecurityConfig::save(['hsts_max_age' => 63072000, 'hsts_subdomains' => true, 'hsts_preload' => true]);
    $this->get('https://localhost/')->assertHeader('Strict-Transport-Security', 'max-age=63072000; includeSubDomains; preload');

    SecurityConfig::save(['hsts' => false]);
    $this->get('https://localhost/')->assertHeaderMissing('Strict-Transport-Security');
});

it('keeps grouped CSP reports, ignores bad ones, and lets an administrator clear them', function () {
    $report = ['csp-report' => ['document-uri' => url('/about?x=1'), 'violated-directive' => 'script-src-elem', 'effective-directive' => 'script-src-elem', 'blocked-uri' => 'https://evil.example/x.js']];

    $this->postJson('/qalam/csp-report', $report)->assertNoContent();
    $this->postJson('/qalam/csp-report', $report)->assertNoContent();
    $this->call('POST', '/qalam/csp-report', [], [], [], ['CONTENT_TYPE' => 'application/csp-report'], 'not json')->assertNoContent();
    $this->call('POST', '/qalam/csp-report', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['csp-report' => ['effective-directive' => str_repeat('x', 20000)]]))->assertNoContent();
    $this->postJson('/qalam/csp-report', [['type' => 'csp-violation', 'body' => ['documentURL' => url('/'), 'effectiveDirective' => 'script-src', 'blockedURL' => 'inline']]])->assertNoContent();

    $all = array_values(CspReports::all());
    expect($all)->toHaveCount(2)
        ->and(collect($all)->firstWhere('blocked', 'https://evil.example/x.js'))->toMatchArray(['directive' => 'script-src-elem', 'page' => '/about', 'count' => 2]);

    $this->actingAs(User::factory()->role('admin')->create());
    Livewire::test(SecuritySettings::class)->assertSee('https://evil.example/x.js')->call('clearReports');
    expect(CspReports::all())->toBe([]);
});

it('saves the security settings within their limits, for administrators only', function () {
    $this->actingAs(User::factory()->role('editor')->create())->get('/admin/security')->assertForbidden();
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(SecuritySettings::class)->set('data.password_min', 4)->call('save')->assertHasFormErrors(['password_min']);
    Livewire::test(SecuritySettings::class)->set('data.csp', 'enforce')->set('data.audit_days', 30)->set('data.max_attempts', 7)->call('save')->assertHasNoFormErrors();

    expect(SecurityConfig::get())->toMatchArray(['csp' => 'enforce', 'audit_days' => 30, 'max_attempts' => 7]);
});

it('records dashboard changes with masked secrets, and tells web, API and command entries apart', function () {
    $admin = User::factory()->role('admin')->create(['name' => 'Mona']);
    $this->actingAs($admin);

    $post = Post::factory()->create(['title' => 'First title']);
    $post->update(['title' => 'Second title']);
    $admin->update(['password' => 'a-new-password-1']);

    $updated = ActivityLog::query()->where('action', 'post.updated')->first();
    expect(ActivityLog::query()->where('action', 'post.created')->exists())->toBeTrue()
        ->and($updated->user_name)->toBe('Mona')
        ->and($updated->source)->toBe('web')
        ->and($updated->changes['before']['title'] ?? null)->toBe('First title')
        ->and($updated->changes['after']['title'] ?? null)->toBe('Second title')
        ->and(json_encode(ActivityLog::query()->where('action', 'user.updated')->first()?->changes))->not->toContain('a-new-password-1');

    $entry = Audit::record('test.secret', 'x', ['api_key' => 'sk_live_123', 'nested' => ['password' => 'p', 'kept' => 'yes'], 'long' => str_repeat('a', 5000)]);
    expect($entry->properties['api_key'])->not->toBe('sk_live_123')
        ->and($entry->properties['nested']['kept'])->toBe('yes')
        ->and($entry->properties['nested']['password'])->not->toBe('p')
        ->and(mb_strlen($entry->properties['long']))->toBeLessThan(5000);

    Audit::setSource('api');
    expect(Audit::record('test.api')?->source)->toBe('api');
    Audit::setSource('nonsense');
    expect(Audit::source())->toBe('web');

    Audit::command('qalam:user:create', ['command' => 'qalam:user:create', 'email' => 'new@example.com'], ['password' => 'cli-secret-9', 'force' => true, 'name' => null], 0);
    $cli = ActivityLog::query()->where('action', 'cli.command')->first();
    expect($cli->source)->toBe('cli')
        ->and($cli->subject)->toBe('qalam:user:create')
        ->and($cli->properties['arguments'])->toBe(['email' => 'new@example.com'])
        ->and($cli->properties['options']['force'])->toBeTrue()
        ->and(json_encode($cli->properties))->not->toContain('cli-secret-9');
});

it('lets the audit.entry filter change or drop entries, and prunes old ones nightly', function () {
    Hooks::filter('audit.entry', fn (array $entry) => $entry['action'] === 'test.drop' ? [] : $entry);

    expect(Audit::record('test.drop'))->toBeNull()->and(Audit::record('test.keep'))->not->toBeNull();

    SecurityConfig::save(['audit_days' => 30]);
    ActivityLog::query()->create(['action' => 'old.one', 'source' => 'web'])->forceFill(['created_at' => now()->subDays(40)])->saveQuietly();
    expect(NightlyChecks::pruneAudit())->toBe(1)->and(ActivityLog::query()->where('action', 'old.one')->exists())->toBeFalse();

    SecurityConfig::save(['audit_days' => 0]);
    ActivityLog::query()->create(['action' => 'old.two', 'source' => 'web'])->forceFill(['created_at' => now()->subYears(5)])->saveQuietly();
    expect(NightlyChecks::pruneAudit())->toBe(0);
});

it('shows the audit log to administrators only and exports the filtered rows as safe CSV', function () {
    $admin = User::factory()->role('admin')->create();
    Audit::record('test.export', '=HYPERLINK("http://evil")', ['n' => 1], user: $admin);
    Audit::record('test.other', 'plain', user: $admin);

    $this->actingAs(User::factory()->role('editor')->create())->get('/admin/security/audit-log')->assertForbidden();
    $this->flushSession();
    $this->actingAs($admin)->get('/admin/security/audit-log')->assertOk()->assertSee('test.export');

    $csv = Livewire::test(ListAuditLog::class)->filterTable('action', 'test.export')->instance()->export();
    ob_start();
    $csv->sendContent();
    $body = (string) ob_get_clean();

    expect($body)->toStartWith("\xEF\xBB\xBF")
        ->toContain("'=HYPERLINK")
        ->not->toContain('test.other');
});

it('keeps the shared visitor nonce when one page is cleared, so other cached pages keep working', function () {
    $nonce = fn () => tap(policyNonce((string) $this->get('/')->headers->get('Content-Security-Policy-Report-Only')), fn () => Csp::reset());
    $first = $nonce();

    app(\App\Core\Cache\PageCache::class)->forget('/some-post');
    app(\App\Core\Cache\PageCache::class)->renew();

    expect($nonce())->toBe($first);

    app(\App\Core\Cache\PageCache::class)->flush();

    expect($nonce())->not->toBe($first);
});
