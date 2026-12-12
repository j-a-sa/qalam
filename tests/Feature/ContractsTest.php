<?php

use App\Contracts\AdminNotifier;
use App\Contracts\ContentRepository;
use App\Contracts\MediaLibrary;
use App\Contracts\PageCacheStore;
use App\Contracts\Searcher;
use App\Contracts\SettingsStore;
use App\Core\Cache\PageCache;
use App\Core\Settings\Settings;
use App\Models\Post;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

it('binds every core contract in the container', function () {
    expect(app(SettingsStore::class))->toBe(app(Settings::class))
        ->and(app(PageCacheStore::class))->toBe(app(PageCache::class))
        ->and(app(Searcher::class))->toBeInstanceOf(Searcher::class)
        ->and(app(ContentRepository::class))->toBeInstanceOf(ContentRepository::class)
        ->and(app(MediaLibrary::class))->toBeInstanceOf(MediaLibrary::class)
        ->and(app(AdminNotifier::class))->toBeInstanceOf(AdminNotifier::class);

    app(SettingsStore::class)->set('general.tagline', 'Through the contract');

    expect(app(Settings::class)->get('general.tagline'))->toBe('Through the contract');
});

it('reads published content through the repository', function () {
    $old = Post::factory()->published()->create(['slug' => 'old', 'locale' => 'ar', 'published_at' => now()->subDays(2)]);
    $new = Post::factory()->published()->create(['slug' => 'new', 'locale' => 'ar', 'published_at' => now()->subDay()]);
    Post::factory()->create(['slug' => 'draft', 'status' => 'draft']);
    $content = app(ContentRepository::class);

    expect($content->find($old->id)?->is($old))->toBeTrue()
        ->and($content->findBySlug('new')?->is($new))->toBeTrue()
        ->and($content->findBySlug('draft'))->toBeNull()
        ->and($content->findBySlug('new', locale: 'en'))->toBeNull()
        ->and($content->published(limit: 5)->pluck('slug')->all())->toBe(['new', 'old'])
        ->and($content->url($new))->toEndWith('/new')
        ->and($content->translations($new)->keys()->all())->toBe(['ar']);
});

it('adds files to the media library only when their real type is accepted', function () {
    Storage::fake('uploads');
    $png = tempnam(sys_get_temp_dir(), 'qm');
    file_put_contents($png, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
    $fake = tempnam(sys_get_temp_dir(), 'qm');
    file_put_contents($fake, 'plain text, not an image');

    $media = app(MediaLibrary::class)->store($png, 'dot.png', ['folder' => 'Icons']);

    expect($media->mime)->toBe('image/png')
        ->and($media->original_name)->toBe('dot.png')
        ->and(app(MediaLibrary::class)->find($media->id)?->is($media))->toBeTrue()
        ->and(app(MediaLibrary::class)->url($media))->toContain($media->path);
    Storage::disk('uploads')->assertExists($media->path);

    expect(fn () => app(MediaLibrary::class)->store($fake, 'x.php'))->toThrow(InvalidArgumentException::class);

    @unlink($png);
    @unlink($fake);
});

it('emails the administrators', function () {
    Mail::fake();
    $notifier = app(AdminNotifier::class);

    expect($notifier->mailAdmins('Hi', 'Body'))->toBe(0);

    Role::findOrCreate('admin');
    User::factory()->create(['email' => 'one@example.test'])->assignRole('admin');
    User::factory()->create(['email' => 'two@example.test']);

    expect($notifier->adminEmails())->toBe(['one@example.test'])
        ->and($notifier->mailAdmins('Hi', 'Body'))->toBe(1);
});
