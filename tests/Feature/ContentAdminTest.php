<?php

use App\Filament\Pages\SiteSettings;
use App\Filament\Resources\Posts\Pages\CreatePost;
use App\Filament\Resources\Posts\Pages\EditPost;
use App\Models\Category;
use App\Models\Post;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Livewire\Livewire;

function settingsForm(array $overrides = []): array
{
    return array_replace_recursive([
        'general' => ['site_title' => 'موقعي', 'tagline' => null, 'default_locale' => 'ar', 'logo' => null, 'favicon' => null],
        'datetime' => ['calendar' => 'gregorian', 'preset' => 'long', 'custom_format' => null, 'time_format' => '12', 'numerals' => 'western', 'timezone' => 'Asia/Riyadh', 'first_day_of_week' => 'sunday'],
        'reading' => ['front_page' => 'posts', 'front_page_id' => null, 'posts_page_id' => null],
        'appearance' => ['credit_badge' => true],
        'seo' => ['meta_description' => null, 'allow_indexing' => true],
        'mail' => ['mailer' => 'mail', 'host' => null, 'port' => 587, 'encryption' => 'tls', 'username' => null, 'password' => null, 'from_address' => null, 'from_name' => null],
    ], $overrides);
}

it('renders every content screen for an admin', function (string $url) {
    $this->actingAs(User::factory()->role('admin')->create())->get($url)->assertOk();
})->with([
    '/admin/posts', '/admin/posts/create',
    '/admin/pages', '/admin/pages/create',
    '/admin/categories', '/admin/categories/create',
    '/admin/tags', '/admin/tags/create',
    '/admin/media', '/admin/media/create',
    '/admin/menus', '/admin/menus/create',
    '/admin/settings',
    '/admin/profile',
]);

it('renders the post editor for an existing post', function () {
    $admin = User::factory()->role('admin')->create();
    $post = Post::factory()->create(['author_id' => $admin->id]);

    $this->actingAs($admin)->get("/admin/posts/{$post->id}/edit")->assertOk()->assertSee('wire:model="data.title"', false);
});

it('creates a post from the editor', function () {
    $admin = User::factory()->role('admin')->create();
    $category = Category::query()->create(['name' => 'أخبار', 'locale' => 'ar']);

    $this->actingAs($admin);

    Livewire::test(CreatePost::class)
        ->fillForm([
            'title' => 'أول مقالة',
            'status' => Post::PUBLISHED,
            'locale' => 'ar',
            'categories' => [$category->id],
            'content' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'نص']]]]],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $post = Post::query()->firstOrFail();

    expect($post->slug)->toBe('أول-مقالة')
        ->and($post->type)->toBe(Post::TYPE_POST)
        ->and($post->author_id)->toBe($admin->id)
        ->and($post->categories->pluck('id')->all())->toBe([$category->id])
        ->and($post->isPublished())->toBeTrue();
});

it('shows authors only their own posts and blocks editing others', function () {
    $author = User::factory()->role('author')->create();
    $mine = Post::factory()->create(['author_id' => $author->id, 'title' => 'مقالتي']);
    $other = Post::factory()->create(['title' => 'مقالة غيري']);

    $this->actingAs($author)->get('/admin/posts')->assertOk()->assertSee('مقالتي')->assertDontSee('مقالة غيري');
    $this->actingAs($author)->get("/admin/posts/{$mine->id}/edit")->assertOk();
    $this->actingAs($author)->get("/admin/posts/{$other->id}/edit")->assertNotFound();
});

it('keeps authors out of pages, taxonomies, menus and settings', function (string $url) {
    $this->actingAs(User::factory()->role('author')->create())->get($url)->assertForbidden();
})->with(['/admin/pages', '/admin/categories', '/admin/menus', '/admin/settings']);

it('lets editors manage pages and taxonomies but not settings', function () {
    $editor = User::factory()->role('editor')->create();

    $this->actingAs($editor)->get('/admin/pages')->assertOk();
    $this->actingAs($editor)->get('/admin/categories')->assertOk();
    $this->actingAs($editor)->get('/admin/settings')->assertForbidden();
});

it('keeps the author when an editor edits someone else\'s post', function () {
    $author = User::factory()->role('author')->create();
    $editor = User::factory()->role('editor')->create();
    $post = Post::factory()->create(['author_id' => $author->id]);

    $this->actingAs($editor);

    Livewire::test(EditPost::class, ['record' => $post->getRouteKey()])
        ->fillForm(['title' => 'عنوان جديد'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($post->fresh())->title->toBe('عنوان جديد')->author_id->toBe($author->id);
});

it('saves site settings and encrypts the SMTP password', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(SiteSettings::class)
        ->fillForm(settingsForm([
            'datetime' => ['calendar' => 'hijri', 'time_format' => '24', 'numerals' => 'arabic', 'first_day_of_week' => 'saturday'],
            'mail' => ['mailer' => 'smtp', 'host' => 'smtp.example.com', 'username' => 'u', 'password' => 'secret-pass'],
        ]))
        ->call('save')
        ->assertHasNoFormErrors();

    $settings = app(App\Core\Settings\Settings::class);
    $settings->flush();

    expect($settings->get('general.site_title'))->toBe('موقعي')
        ->and($settings->get('datetime.calendar'))->toBe('hijri')
        ->and($settings->get('mail.password'))->not->toBe('secret-pass')
        ->and(Crypt::decryptString($settings->get('mail.password')))->toBe('secret-pass')
        ->and(qalam_date('2026-11-24 12:00:00', false, 'ar'))->toBe('١٤ جمادى الآخرة ١٤٤٨ هـ');
});

it('keeps the stored SMTP password when the field is left empty', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    $settings = app(App\Core\Settings\Settings::class);
    $settings->set('mail.password', Crypt::encryptString('keep-me'));

    Livewire::test(SiteSettings::class)
        ->fillForm(settingsForm(['mail' => ['mailer' => 'smtp', 'host' => 'h']]))
        ->call('save')
        ->assertHasNoFormErrors();

    $settings->flush();

    expect(Crypt::decryptString($settings->get('mail.password')))->toBe('keep-me');
});

it('offers creating tags from the post editor only to users who may manage tags', function () {
    $author = User::factory()->role('author')->create();
    expect($author->can('create', \App\Models\Tag::class))->toBeFalse();

    $this->actingAs($author);
    Livewire::test(CreatePost::class)
        ->assertActionDoesNotExist(\Filament\Actions\Testing\TestAction::make('createOption')->schemaComponent('tags'));

    $this->actingAs(User::factory()->role('admin')->create());
    Livewire::test(CreatePost::class)
        ->assertActionExists(\Filament\Actions\Testing\TestAction::make('createOption')->schemaComponent('tags'))
        ->callAction(\Filament\Actions\Testing\TestAction::make('createOption')->schemaComponent('tags'), ['name' => 'وسم جديد']);

    expect(\App\Models\Tag::query()->where('name', 'وسم جديد')->exists())->toBeTrue();
});

it('saves site settings and falls back to the default icon when a saved image file no longer exists', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    $settings = app(App\Core\Settings\Settings::class);
    $settings->setMany(['general.favicon' => 'branding/gone.png', 'general.logo' => 'branding/gone-logo.webp']);

    Livewire::test(SiteSettings::class)
        ->call('save')
        ->assertHasNoFormErrors();

    $settings->flush();

    expect($settings->get('general.favicon'))->toBeNull()
        ->and($settings->get('general.logo'))->toBeNull();
    $this->get('/')->assertOk()->assertSee('brand/favicon.svg', false);
});

it('saves site settings when the saved icon lives outside the branding folder', function () {
    Illuminate\Support\Facades\Storage::fake('uploads');
    Illuminate\Support\Facades\Storage::disk('uploads')->put('blueway/favicon.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
    $this->actingAs(User::factory()->role('admin')->create());
    $settings = app(App\Core\Settings\Settings::class);
    $settings->set('general.favicon', 'blueway/favicon.png');

    Livewire::test(SiteSettings::class)
        ->call('save')
        ->assertHasNoFormErrors();

    $settings->flush();

    expect($settings->get('general.favicon'))->toBe('blueway/favicon.png');
});

it('still refuses a different existing file submitted as a settings image', function () {
    Illuminate\Support\Facades\Storage::fake('uploads');
    Illuminate\Support\Facades\Storage::disk('uploads')->put('blueway/favicon.png', 'x');
    Illuminate\Support\Facades\Storage::disk('uploads')->put('someone/else.png', 'x');
    $this->actingAs(User::factory()->role('admin')->create());
    app(App\Core\Settings\Settings::class)->set('general.favicon', 'blueway/favicon.png');

    Livewire::test(SiteSettings::class)
        ->set('data.general.favicon', ['x' => 'someone/else.png'])
        ->call('save')
        ->assertHasFormErrors(['general.favicon']);
});

it('saves site settings when the saved logos live outside the branding folder', function () {
    Illuminate\Support\Facades\Storage::fake('uploads');
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    Illuminate\Support\Facades\Storage::disk('uploads')->put('blueway/logo-white.png', $png);
    Illuminate\Support\Facades\Storage::disk('uploads')->put('blueway/logo.png', $png);
    $this->actingAs(User::factory()->role('admin')->create());
    $settings = app(App\Core\Settings\Settings::class);
    $settings->setMany(['general.logo_light' => 'blueway/logo-white.png', 'general.logo' => 'blueway/logo.png']);

    Livewire::test(SiteSettings::class)
        ->call('save')
        ->assertHasNoFormErrors();

    $settings->flush();

    expect($settings->get('general.logo_light'))->toBe('blueway/logo-white.png')
        ->and($settings->get('general.logo'))->toBe('blueway/logo.png');
});
