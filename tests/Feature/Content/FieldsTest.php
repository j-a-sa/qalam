<?php

use App\Content\ContentTypes;
use App\Content\Models\ContentType;
use App\Content\Models\FieldGroup;
use App\Content\Models\FieldValue;
use App\Content\Values;
use App\Filament\Resources\Content\Entries\EntryResource;
use App\Filament\Resources\Content\Entries\Pages\CreateEntry;
use App\Filament\Resources\Content\Entries\Pages\EditEntry;
use App\Filament\Resources\Content\Types\ContentTypeResource;
use App\Filament\Resources\Content\Types\Pages\CreateContentType;
use App\Filament\Resources\Posts\Pages\CreatePost;
use App\Filament\Resources\Posts\Pages\EditPost;
use App\Models\Post;
use App\Models\User;
use App\Themes\ViewData;
use Livewire\Livewire;

beforeEach(function () {
    ContentTypes::forget();
    Values::forget();

    $this->type = ContentType::query()->create(['name' => 'مشروع', 'plural' => 'المشاريع', 'slug' => 'projects', 'per_page' => 12]);
    FieldGroup::query()->create([
        'title' => 'تفاصيل المشروع',
        'locations' => ['projects'],
        'position' => 'main',
        'show_on_frontend' => true,
        'fields' => [
            ['label' => 'العميل', 'name' => 'client', 'type' => 'text', 'required' => true],
            ['label' => 'الحالة', 'name' => 'status', 'type' => 'select', 'options' => "done|منجز\nongoing|قيد التنفيذ"],
            ['label' => 'الموقع', 'name' => 'website', 'type' => 'url'],
            ['label' => 'المساحة', 'name' => 'area', 'type' => 'number'],
        ],
    ]);
    FieldGroup::query()->create([
        'title' => 'المصدر',
        'locations' => ['post'],
        'position' => 'side',
        'fields' => [['label' => 'رابط المصدر', 'name' => 'source', 'type' => 'url']],
    ]);
    $this->admin = User::factory()->role('admin')->create();
});

it('creates and edits entries of a custom type with their fields', function () {
    $this->actingAs($this->admin);

    Livewire::withQueryParams(['type' => 'projects'])->test(CreateEntry::class)
        ->assertFormSet(['type' => 'projects'])
        ->fillForm(['title' => 'برج الريان', 'status' => Post::PUBLISHED, 'locale' => 'ar', 'qalam_fields.client' => '', 'qalam_fields.status' => 'done'])
        ->call('create')
        ->assertHasFormErrors(['qalam_fields.client' => 'required']);

    Livewire::withQueryParams(['type' => 'projects'])->test(CreateEntry::class)
        ->fillForm([
            'title' => 'برج الريان',
            'slug' => 'al-rayan-tower',
            'status' => Post::PUBLISHED,
            'locale' => 'ar',
            'qalam_fields.client' => 'شركة الريان',
            'qalam_fields.status' => 'done',
            'qalam_fields.website' => 'https://rayan.example.com',
            'qalam_fields.area' => '1250',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $post = Post::query()->where('type', 'projects')->sole();
    expect($post->author_id)->toBe($this->admin->id)
        ->and(FieldValue::query()->where('post_id', $post->id)->sole()->values)->toBe(['client' => 'شركة الريان', 'status' => 'done', 'website' => 'https://rayan.example.com', 'area' => 1250]);

    Values::forget();
    Livewire::test(EditEntry::class, ['record' => $post->getRouteKey()])
        ->assertFormSet(['qalam_fields.client' => 'شركة الريان', 'type' => 'projects'])
        ->fillForm(['qalam_fields.client' => 'مجموعة الريان', 'qalam_fields.website' => null])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(FieldValue::query()->sole()->values)->toBe(['client' => 'مجموعة الريان', 'status' => 'done', 'area' => 1250])
        ->and($post->fresh()->type)->toBe('projects');

    $this->get(EntryResource::getUrl('index', ['tab' => 'projects']))->assertOk()->assertSee('برج الريان');
});

it('adds field groups to regular posts', function () {
    $this->actingAs($this->admin);

    Livewire::test(CreatePost::class)
        ->fillForm(['title' => 'خبر', 'status' => Post::DRAFT, 'locale' => 'ar', 'qalam_fields.source' => 'https://news.example.com/a'])
        ->call('create')
        ->assertHasNoFormErrors();

    $post = Post::query()->where('type', 'post')->sole();
    expect(Values::raw($post))->toBe(['source' => 'https://news.example.com/a'])
        ->and(ViewData::post($post, false)['fields'])->toBe(['source' => 'https://news.example.com/a']);

    Livewire::test(EditPost::class, ['record' => $post->getRouteKey()])->assertFormSet(['qalam_fields.source' => 'https://news.example.com/a']);
});

it('serves single, archive, URLs and sitemap for custom types', function () {
    $post = Post::factory()->published()->create(['type' => 'projects', 'title' => 'برج الريان', 'slug' => 'al-rayan-tower', 'locale' => 'ar']);
    FieldValue::query()->create(['post_id' => $post->id, 'values' => ['client' => 'شركة الريان', 'status' => 'ongoing', 'website' => 'https://rayan.example.com/']]);
    Post::factory()->create(['type' => 'projects', 'title' => 'مسودة سرية', 'slug' => 'draft-project', 'status' => Post::DRAFT]);

    expect(ViewData::postUrl($post))->toBe(url('/projects/al-rayan-tower'));

    $this->get('/projects/al-rayan-tower')->assertOk()
        ->assertSee('برج الريان')
        ->assertSee('شركة الريان')
        ->assertSee('قيد التنفيذ')
        ->assertSee('rayan.example.com</a>', false);

    $this->get('/projects')->assertOk()->assertSee('المشاريع')->assertSee('برج الريان')->assertDontSee('مسودة سرية');
    $this->get('/projects/draft-project')->assertNotFound();
    $this->get('/projects/missing')->assertNotFound();
    $this->get('/blog/al-rayan-tower')->assertNotFound();

    $this->get('/sitemap.xml')->assertOk()->assertSee(url('/projects/al-rayan-tower'), false)->assertSee(url('/projects'), false)->assertDontSee('draft-project');

    $this->type->update(['has_archive' => false]);
    $this->get('/projects')->assertNotFound();
});

it('validates content type slugs and protects types that have entries', function () {
    $this->actingAs($this->admin);

    Livewire::test(CreateContentType::class)
        ->fillForm(['name' => 'تصنيف', 'plural' => 'تصنيفات', 'slug' => 'category'])
        ->call('create')
        ->assertHasFormErrors(['slug']);

    Livewire::test(CreateContentType::class)
        ->fillForm(['name' => 'عقار', 'plural' => 'العقارات', 'slug' => 'Real Estate'])
        ->call('create')
        ->assertHasFormErrors(['slug']);

    Livewire::test(CreateContentType::class)
        ->fillForm(['name' => 'عقار', 'plural' => 'العقارات', 'slug' => 'listings', 'per_page' => 12, 'sort' => 0])
        ->call('create')
        ->assertHasNoFormErrors();
    expect(ContentTypes::type('listings'))->not->toBeNull();

    expect(ContentTypeResource::canDelete($this->type))->toBeTrue();
    Post::factory()->create(['type' => 'projects']);
    expect(ContentTypeResource::canDelete($this->type))->toBeFalse();
});

it('keeps fields and types away from authors', function () {
    $author = User::factory()->role('author')->create();
    $this->actingAs($author);

    expect(ContentTypeResource::canViewAny())->toBeFalse()
        ->and(EntryResource::canViewAny())->toBeTrue();

    $other = Post::factory()->create(['type' => 'projects', 'title' => 'مشروع غيري']);
    $this->get(EntryResource::getUrl('index'))->assertOk()->assertDontSee('مشروع غيري');
    $this->get(EntryResource::getUrl('edit', ['record' => $other]))->assertNotFound();
});
