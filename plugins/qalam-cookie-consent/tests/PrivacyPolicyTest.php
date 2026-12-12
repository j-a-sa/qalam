<?php

use App\Core\Settings\Settings;
use App\Models\Post;
use App\Models\User;
use App\Plugins\PluginManager;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use QalamCookieConsent\Filament\PrivacyPolicyPage;
use QalamCookieConsent\PrivacyPolicy;
use QalamCookieConsent\Store;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    expect(app(PluginManager::class)->activate('qalam-cookie-consent'))->toBe([]);
});

function qppForm(array $overrides = []): array
{
    return array_replace([
        'business' => 'Example Co',
        'email' => 'privacy@example.com',
        'address' => 'Riyadh',
        'country' => 'sa',
        'country_name' => '',
        'collects' => ['contact_forms'],
        'processors' => '',
        'retention' => '24',
    ], $overrides);
}

it('prefills what the site collects from the active plugins and the cookie scan', function () {
    $plugins = app(PluginManager::class);
    expect($plugins->activate('qalam-saudi-business'))->toBe([])
        ->and($plugins->activate('qalam-store'))->toBe([])
        ->and($plugins->activate('qalam-comments'))->toBe([]);
    Store::saveResult(['scanned_at' => now()->toIso8601String(), 'pages' => ['/'], 'cookies' => [['name' => '_ga', 'sources' => ['header']]], 'trackers' => [], 'warnings' => []]);

    $defaults = PrivacyPolicy::defaults();

    expect($defaults['collects'])->toContain('orders')->toContain('comments')->toContain('analytics')
        ->not->toContain('newsletter')->not->toContain('ads')
        ->and($defaults['country'])->toBe('sa')
        ->and(PrivacyPolicy::services())->toContain('Google Analytics');
});

it('generates a draft page with the sections the site needs', function () {
    $plugins = app(PluginManager::class);
    expect($plugins->activate('qalam-analytics'))->toBe([]);
    app(Settings::class)->set('plugin.qalam-analytics', ['meta' => '123456789012345']);
    $admin = User::factory()->role('admin')->create();
    $this->actingAs($admin);

    Livewire::test(PrivacyPolicyPage::class)
        ->assertOk()
        ->assertSee(__('qalam-cookie-consent::messages.privacy_disclaimer'))
        ->fillForm(qppForm(['collects' => ['orders', 'analytics', 'newsletter'], 'processors' => 'Moyasar']))
        ->callAction('generate')
        ->assertHasNoFormErrors()
        ->assertNotified();

    $page = Post::query()->ofType(Post::TYPE_PAGE)->sole();
    $html = (string) $page->content_html;

    expect($page->status)->toBe(Post::DRAFT)
        ->and($page->locale)->toBe('ar')
        ->and($page->title)->toBe('سياسة الخصوصية')
        ->and($page->author_id)->toBe($admin->id)
        ->and($html)->toContain('نظام حماية البيانات الشخصية')
        ->toContain(e(__('qalam-cookie-consent::messages.pp.collect_orders', [], 'ar')))
        ->toContain(e(__('qalam-cookie-consent::messages.pp.collect_newsletter', [], 'ar')))
        ->toContain(e(__('qalam-cookie-consent::messages.pp.h_payments', [], 'ar')))
        ->toContain('Moyasar')
        ->toContain('Meta Pixel')
        ->toContain('{{cookie-list}}')
        ->toContain('privacy&#64;example.com')
        ->not->toContain(e(__('qalam-cookie-consent::messages.pp.collect_comments', [], 'ar')));

    $en = PrivacyPolicy::document(qppForm(['country' => 'other', 'country_name' => 'Egypt']), 'en');
    $text = json_encode($en, JSON_UNESCAPED_UNICODE);

    expect($text)->toContain('Privacy')->toContain('Egypt')->not->toContain('PDPL')->not->toContain('Moyasar')
        ->and(collect($en['content'])->where('type', 'heading')->pluck('content.0.text')->all())->toContain('Contact us')->not->toContain('Payments');
});

it('makes a linked page in each language of a multilingual site', function () {
    app(\App\Core\Settings\Settings::class)->set('languages.enabled', ['ar', 'en']);
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(PrivacyPolicyPage::class)->fillForm(qppForm())->callAction('generate')->assertHasNoFormErrors();

    $pages = Post::query()->ofType(Post::TYPE_PAGE)->get()->keyBy('locale');

    expect($pages->keys()->sort()->values()->all())->toBe(['ar', 'en'])
        ->and($pages['en']->title)->toBe('Privacy Policy')
        ->and($pages['en']->translation_group)->toBe($pages['ar']->translation_group)
        ->and($pages['en']->content_html)->toContain('Personal Data Protection Law');
});

it('escapes what the owner types and keeps out raw HTML', function () {
    PrivacyPolicy::generate(qppForm([
        'business' => '<script>alert(1)</script>Shop',
        'address' => '<img src=x onerror=alert(2)>',
        'processors' => '<b>Pay</b>',
        'email' => 'not-an-email"><script>',
        'collects' => ['orders', '<iframe>'],
        'retention' => '<svg>',
    ]));

    $page = Post::query()->ofType(Post::TYPE_PAGE)->sole();
    $html = (string) $page->content_html;

    expect($html)->not->toContain('<script')->not->toContain('<img')->not->toContain('<b>Pay')->not->toContain('<iframe')->not->toContain('<svg')
        ->toContain('&lt;script&gt;alert(1)&lt;/script&gt;Shop')
        ->toContain('&lt;b&gt;Pay&lt;/b&gt;')
        ->and(PrivacyPolicy::stored()['form']['email'])->toBe('')
        ->and(PrivacyPolicy::stored()['form']['retention'])->toBe('24');

    $types = [];
    $content = $page->content;
    array_walk_recursive($content, function ($value, $key) use (&$types) {
        if ($key === 'type') {
            $types[$value] = true;
        }
    });

    expect(array_keys($types))->each->toBeIn(['doc', 'heading', 'paragraph', 'bulletList', 'listItem', 'text']);
});

it('updates the page it created before instead of making another, after confirmation', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(PrivacyPolicyPage::class)->fillForm(qppForm())->callAction('generate')->assertHasNoFormErrors();
    $page = Post::query()->ofType(Post::TYPE_PAGE)->sole();
    $page->update(['status' => Post::PUBLISHED]);

    Livewire::test(PrivacyPolicyPage::class)
        ->assertFormSet(['business' => 'Example Co'])
        ->assertActionExists(TestAction::make('generate'), fn ($action) => $action->isConfirmationRequired())
        ->fillForm(['business' => 'New Name Ltd'])
        ->callAction('generate')
        ->assertHasNoFormErrors();

    expect(Post::query()->ofType(Post::TYPE_PAGE)->count())->toBe(1)
        ->and($page->fresh()->content_html)->toContain('New Name Ltd')->not->toContain('Example Co')
        ->and($page->fresh()->status)->toBe(Post::PUBLISHED)
        ->and($page->revisions()->count())->toBe(1);

    $page->delete();
    PrivacyPolicy::generate(qppForm());

    expect(Post::query()->ofType(Post::TYPE_PAGE)->count())->toBe(1)
        ->and(Post::query()->ofType(Post::TYPE_PAGE)->sole()->status)->toBe(Post::DRAFT);
});

it('is only for staff who manage settings and pages', function () {
    $this->actingAs(User::factory()->role('editor')->create());

    expect(PrivacyPolicyPage::canAccess())->toBeFalse();
    $this->get(PrivacyPolicyPage::getUrl())->assertForbidden();
});
