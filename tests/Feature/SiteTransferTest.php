<?php

use App\Content\ContentTypes;
use App\Content\Models\ContentType;
use App\Content\Models\FieldGroup;
use App\Content\Values;
use App\Core\Settings\Settings;
use App\Core\Transfer\ExportFormat;
use App\Core\Transfer\SiteExporter;
use App\Core\Transfer\SiteImporter;
use App\Filament\Pages\MaintenanceTools\Tools;
use App\Models\Category;
use App\Models\Media;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Post;
use App\Models\Tag;
use App\Models\ToolRun;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

afterEach(function () {
    File::deleteDirectory(SiteExporter::directory());
    File::deleteDirectory(SiteImporter::directory());
});

function transferSite(): array
{
    config(['app.url' => 'https://old.example']);
    Storage::fake('uploads');
    Storage::disk('uploads')->put('2026/12/pic.png', 'png-bytes');
    Storage::disk('uploads')->put('2026/12/pic-150x150.png', 'thumb-bytes');

    $author = User::factory()->role('editor')->create(['name' => 'سارة', 'email' => 'sara@example.com']);
    $media = Media::withoutEvents(fn () => Media::query()->create([
        'path' => '2026/12/pic.png', 'filename' => 'pic.png', 'original_name' => 'pic.png', 'mime' => 'image/png', 'size' => 9,
        'variants' => ['thumbnail' => ['path' => '2026/12/pic-150x150.png', 'width' => 150, 'height' => 150]], 'uploaded_by' => $author->id,
    ]));
    $parent = Category::query()->create(['locale' => 'ar', 'name' => 'أخبار', 'slug' => 'news']);
    $child = Category::query()->create(['locale' => 'ar', 'name' => 'محلي', 'slug' => 'local', 'parent_id' => $parent->id]);
    $tag = Tag::query()->create(['locale' => 'ar', 'name' => 'قلم', 'slug' => 'qalam']);

    ContentType::query()->create(['name' => 'Book', 'plural' => 'Books', 'slug' => 'books']);
    FieldGroup::query()->create(['title' => 'Book details', 'locations' => ['books'], 'position' => 'main', 'fields' => [
        ['label' => 'Cover', 'name' => 'cover', 'type' => 'image'],
        ['label' => 'Related', 'name' => 'related', 'type' => 'relationship', 'multiple' => true, 'post_types' => ['books']],
    ]]);
    ContentTypes::forget();

    $about = Post::factory()->page()->published()->create(['title' => 'من نحن', 'slug' => 'about', 'author_id' => $author->id]);
    $team = Post::factory()->page()->published()->create(['title' => 'الفريق', 'slug' => 'team', 'parent_id' => $about->id]);
    $post = Post::factory()->published()->create([
        'title' => 'مرحبا', 'slug' => 'hello', 'author_id' => $author->id, 'featured_media_id' => $media->id,
        'content' => ['type' => 'doc', 'content' => [
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'رابط', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'https://old.example/team']]]]]],
        ]],
    ]);
    $post->categories()->sync([$child->id]);
    $post->tags()->sync([$tag->id]);

    $second = Post::query()->create(['type' => 'books', 'locale' => 'ar', 'title' => 'كتاب ثانٍ', 'slug' => 'second', 'status' => Post::PUBLISHED]);
    $book = Post::query()->create(['type' => 'books', 'locale' => 'ar', 'title' => 'كتاب', 'slug' => 'book', 'status' => Post::PUBLISHED]);
    Values::store($book, ['cover' => $media->id, 'related' => [$second->id]]);

    $menu = Menu::query()->create(['name' => 'الرئيسية', 'location' => 'primary', 'locale' => 'ar']);
    $top = MenuItem::query()->create(['menu_id' => $menu->id, 'sort' => 0, 'type' => 'page', 'target_id' => $about->id, 'label' => 'من نحن']);
    MenuItem::query()->create(['menu_id' => $menu->id, 'parent_id' => $top->id, 'sort' => 1, 'type' => 'custom', 'label' => 'المتجر', 'url' => 'https://old.example/shop']);

    app(Settings::class)->set('general.tagline', 'شعار الموقع');
    app(Settings::class)->set('mail.password', 'hunter2');
    app(Settings::class)->set('plugin.qalam-demo', ['title' => 'x', 'api_key' => 'sk-secret', 'link' => 'https://old.example/x']);
    app(Settings::class)->set('updates.checked_at', 'now');

    return compact('author', 'media', 'about', 'team', 'post', 'book', 'second', 'menu');
}

function readJsonl(ZipArchive $zip, string $collection): array
{
    return array_map(fn ($line) => json_decode($line, true), array_values(array_filter(explode("\n", (string) $zip->getFromName(ExportFormat::file($collection))))));
}

it('exports content, users without passwords, settings without secrets and media in the open format', function () {
    $site = transferSite();

    expect(Artisan::call('qalam:export', ['--json' => true]))->toBe(0);
    $result = json_decode(Artisan::output(), true);
    $zip = new ZipArchive;
    expect($zip->open($result['data']['path']))->toBeTrue();

    $manifest = json_decode($zip->getFromName('manifest.json'), true);
    expect($manifest)->format->toBe('qalam-export')->version->toBe(1)
        ->and($manifest['site']['url'])->toBe('https://old.example')
        ->and(collect($manifest['collections'])->pluck('name')->all())->toBe(ExportFormat::COLLECTIONS)
        ->and($manifest['media_files'])->toBe(2);

    $users = readJsonl($zip, 'users');
    $sara = collect($users)->firstWhere('email', 'sara@example.com');
    expect($sara)->roles->toBe(['editor'])->not->toHaveKey('password')
        ->and($zip->getFromName('users.jsonl'))->not->toContain('$2y$');

    $posts = collect(readJsonl($zip, 'posts'));
    expect($posts->firstWhere('slug', 'hello'))->categories->toBe([Category::query()->where('slug', 'local')->value('id')])
        ->featured_media_id->toBe($site['media']->id)
        ->and($posts->firstWhere('slug', 'team')['parent_id'])->toBe($site['about']->id)
        ->and($posts->firstWhere('slug', 'book')['fields'])->toBe(['cover' => $site['media']->id, 'related' => [$site['second']->id]]);

    $settings = collect(readJsonl($zip, 'settings'))->keyBy(fn ($s) => $s['group'].'.'.$s['key']);
    expect($settings)->toHaveKey('general.tagline')->not->toHaveKey('mail.password')->not->toHaveKey('updates.checked_at')
        ->and($settings['plugin.qalam-demo']['value'])->toBe(['title' => 'x', 'link' => 'https://old.example/x'])
        ->and($zip->getFromName('settings.jsonl'))->not->toContain('hunter2')->not->toContain('sk-secret');

    $schema = json_decode((string) file_get_contents(base_path('docs/export-format.schema.json')), true, flags: JSON_THROW_ON_ERROR);
    expect(array_keys($manifest))->toContain(...$schema['required'])
        ->and(array_intersect(ExportFormat::COLLECTIONS, array_keys($schema['$defs'])))->toBe(ExportFormat::COLLECTIONS);

    foreach (ExportFormat::COLLECTIONS as $collection) {
        foreach (readJsonl($zip, $collection) as $record) {
            expect(array_keys($record))->toContain(...$schema['$defs'][$collection]['required'])
                ->and(array_diff(array_keys($record), array_keys($schema['$defs'][$collection]['properties'])))->toBe([]);
        }
    }

    expect($zip->getFromName('media/2026/12/pic.png'))->toBe('png-bytes')
        ->and($zip->getFromName('media/2026/12/pic-150x150.png'))->toBe('thumb-bytes')
        ->and(readJsonl($zip, 'menus')[0]['items'])->toHaveCount(2);
    $zip->close();

    expect(SiteExporter::exports())->toHaveCount(1)
        ->and(SiteExporter::path($result['data']['file']))->not->toBeNull()
        ->and(SiteExporter::path('../.env'))->toBeNull();
});

it('imports an export into another site with new ids, linked references and rewritten links', function () {
    transferSite();
    Artisan::call('qalam:export', ['--json' => true]);
    $zipPath = json_decode(Artisan::output(), true)['data']['path'];
    $copy = sys_get_temp_dir().'/qalam-transfer-'.uniqid().'.zip';
    File::copy($zipPath, $copy);

    foreach (['qalam_field_values', 'menu_items', 'menus', 'category_post', 'post_tag', 'posts', 'categories', 'tags', 'media', 'qalam_field_groups', 'qalam_content_types'] as $table) {
        DB::table($table)->delete();
    }

    User::query()->where('email', 'sara@example.com')->delete();
    DB::table('settings')->where('group', 'general')->where('key', 'tagline')->delete();
    app(Settings::class)->set('plugin.qalam-demo', ['title' => 'old', 'api_key' => 'site-own-key']);
    Storage::fake('uploads');
    Post::factory()->published()->create(['slug' => 'filler-1']);
    Post::factory()->published()->create(['slug' => 'filler-2']);
    config(['app.url' => 'https://new.example']);
    ContentTypes::forget();
    Values::forget();
    app(Settings::class)->flush();

    $admin = User::factory()->role('admin')->create();
    expect(Artisan::call('qalam:import', ['file' => $copy, '--json' => true, '--user' => $admin->email]))->toBe(0);
    $result = json_decode(Artisan::output(), true)['data'];

    expect($result['counts']['posts'])->toBe(['created' => 5, 'existing' => 0])
        ->and($result['counts']['users']['created'])->toBe(1);

    $sara = User::query()->where('email', 'sara@example.com')->firstOrFail();
    expect($sara->hasRole('editor'))->toBeTrue();

    $post = Post::query()->where('slug', 'hello')->firstOrFail();
    $media = Media::query()->firstOrFail();
    expect($post->author_id)->toBe($sara->id)
        ->and($post->featured_media_id)->toBe($media->id)
        ->and($post->categories->pluck('slug')->all())->toBe(['local'])
        ->and(Category::query()->where('slug', 'local')->first()->parent?->slug)->toBe('news')
        ->and($post->tags->pluck('slug')->all())->toBe(['qalam'])
        ->and(json_encode($post->content))->toContain('https:\/\/new.example\/team')->not->toContain('old.example')
        ->and(Post::query()->where('slug', 'team')->first()->parent_id)->toBe(Post::query()->where('slug', 'about')->value('id'))
        ->and($media->uploaded_by)->toBe($sara->id)
        ->and(Storage::disk('uploads')->get($media->path))->toBe('png-bytes')
        ->and(Storage::disk('uploads')->exists('2026/12/pic-150x150.png'))->toBeTrue();

    ContentTypes::forget();
    Values::forget();
    $book = Post::query()->where('slug', 'book')->firstOrFail();
    expect(Values::raw($book))->toBe(['cover' => $media->id, 'related' => [Post::query()->where('slug', 'second')->value('id')]]);

    $menu = Menu::query()->with('items')->firstOrFail();
    $items = $menu->items->keyBy('label');
    expect($menu->location)->toBe('primary')
        ->and($items['من نحن']->target_id)->toBe(Post::query()->where('slug', 'about')->value('id'))
        ->and($items['المتجر']->parent_id)->toBe($items['من نحن']->id)
        ->and($items['المتجر']->url)->toBe('https://new.example/shop');

    app(Settings::class)->flush();
    expect(app(Settings::class)->get('general.tagline'))->toBe('شعار الموقع')
        ->and(app(Settings::class)->get('plugin.qalam-demo'))->toBe(['title' => 'x', 'link' => 'https://new.example/x', 'api_key' => 'site-own-key']);

    File::copy($zipPath, $copy);
    Artisan::call('qalam:import', ['file' => $copy, '--json' => true]);
    $again = json_decode(Artisan::output(), true)['data'];
    expect($again['counts']['posts'])->toBe(['created' => 0, 'existing' => 5])
        ->and($again['counts']['media'])->toBe(['created' => 0, 'existing' => 1])
        ->and(Post::query()->where('slug', 'hello')->count())->toBe(1)
        ->and(Menu::query()->count())->toBe(1);

    File::delete($copy);
});

it('refuses archives that are not Qalam exports or carry unsafe names, and skips scripts in media', function () {
    $make = function (array $files): string {
        $path = sys_get_temp_dir().'/qalam-bad-'.uniqid().'.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);

        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }

        $zip->close();

        return $path;
    };
    $manifest = json_encode(['format' => 'qalam-export', 'version' => 1, 'site' => ['url' => 'https://old.example']]);

    expect(fn () => SiteImporter::open($make(['readme.txt' => 'x'])))->toThrow(RuntimeException::class, __('transfer.errors.not_export'))
        ->and(fn () => SiteImporter::open($make(['manifest.json' => json_encode(['format' => 'qalam-export', 'version' => 99])])))->toThrow(RuntimeException::class)
        ->and(fn () => SiteImporter::open($make(['manifest.json' => $manifest, 'media/../../evil.txt' => 'x'])))->toThrow(RuntimeException::class);

    $state = SiteImporter::open($make(['manifest.json' => $manifest, 'media/2026/run.php' => 'plain text', 'media/2026/run.php.jpg' => 'plain text', 'media/2026/page.html' => 'plain text', 'media/2026/ok.png' => 'png', 'notes.txt' => 'x']));
    expect(is_file($state['dir'].'/media/2026/ok.png'))->toBeTrue()
        ->and(is_file($state['dir'].'/media/2026/run.php'))->toBeFalse()
        ->and(is_file($state['dir'].'/media/2026/run.php.jpg'))->toBeFalse()
        ->and(is_file($state['dir'].'/media/2026/page.html'))->toBeFalse()
        ->and(is_file($state['dir'].'/notes.txt'))->toBeFalse();
    SiteImporter::discard($state);

    expect(Artisan::call('qalam:import', ['file' => '/nope.zip']))->toBe(1);
});

it('lets only administrators export, download and import from the Tools page', function () {
    transferSite();
    $editor = User::factory()->role('editor')->create();
    $this->actingAs($editor)->get(Tools::getUrl())->assertForbidden();

    $admin = User::factory()->role('admin')->create();
    $page = Livewire::actingAs($admin)->test(Tools::class)->call('exportSite')->assertSee(__('transfer.heading'));
    $export = SiteExporter::exports()[0] ?? null;

    expect($export)->not->toBeNull()
        ->and(ToolRun::query()->where('tool', 'site_export')->value('status'))->toBe(ToolRun::COMPLETED);

    $page->call('downloadExport', $export['name'])->assertFileDownloaded($export['name']);
    $page->call('downloadExport', '../../.env')->assertNoFileDownloaded();

    Post::query()->where('slug', 'hello')->delete();
    $upload = UploadedFile::fake()->createWithContent('site.zip', (string) file_get_contents(SiteExporter::path($export['name'])));

    Livewire::actingAs($admin)->test(Tools::class)->set('importFile', $upload)->set('importSettings', false)->call('importSite')->assertHasNoErrors();

    $run = ToolRun::query()->where('tool', 'site_import')->latest('id')->first();
    expect($run->status)->toBe(ToolRun::COMPLETED)
        ->and($run->result['counts']['posts'])->toBe(['created' => 0, 'existing' => 5])
        ->and($run->result['counts']['settings'])->toBe(['created' => 0, 'existing' => 0])
        ->and(Post::query()->where('slug', 'hello')->exists())->toBeTrue()
        ->and(glob(SiteImporter::directory().'/*'))->toBe([]);
});
