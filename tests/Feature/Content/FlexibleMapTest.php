<?php

use App\Content\ContentTypes;
use App\Content\FormBuilder;
use App\Content\Models\FieldGroup;
use App\Content\Options;
use App\Content\Values;
use App\Filament\Pages\Content\SiteOptions;
use App\Filament\Resources\Content\Groups\Pages\CreateFieldGroup;
use App\Filament\Resources\Posts\Pages\CreatePost;
use App\Filament\Resources\Posts\Pages\EditPost;
use App\Models\Post;
use App\Models\User;
use App\Themes\ViewData;
use Livewire\Livewire;

beforeEach(function () {
    ContentTypes::forget();
    Values::forget();
    Options::forget();
    $this->fields = [
        ['label' => 'الأقسام', 'name' => 'sections', 'type' => 'flexible', 'layouts' => [
            ['key' => 'hero', 'label' => ['ar' => 'واجهة', 'en' => 'Hero'], 'subfields' => [
                ['label' => 'العنوان', 'name' => 'heading', 'type' => 'text'],
                ['label' => 'النمط', 'name' => 'tone', 'type' => 'select', 'options' => "dark|داكن\nlight|فاتح"],
            ]],
            ['key' => 'quote', 'label' => ['ar' => 'اقتباس'], 'subfields' => [
                ['label' => 'النص', 'name' => 'text', 'type' => 'textarea'],
                ['label' => 'ممنوع', 'name' => 'nested', 'type' => 'repeater'],
            ]],
            ['key' => 'Bad Key', 'label' => ['en' => 'Bad'], 'subfields' => [['label' => 'س', 'name' => 'x', 'type' => 'text']]],
        ]],
        ['label' => 'الموقع', 'name' => 'location', 'type' => 'map'],
        ['label' => 'له فرع', 'name' => 'branch', 'type' => 'checkbox'],
        ['label' => 'موقع الفرع', 'name' => 'branch_map', 'type' => 'map', 'show_when_field' => 'branch', 'show_when_value' => '1'],
        ['label' => 'أقسام الفرع', 'name' => 'branch_sections', 'type' => 'flexible', 'show_when_field' => 'branch', 'show_when_value' => '1', 'layouts' => [
            ['key' => 'hero', 'label' => ['ar' => 'واجهة'], 'subfields' => [['label' => 'العنوان', 'name' => 'heading', 'type' => 'text']]],
        ]],
    ];
    $this->allowed = collect($this->fields)->keyBy('name')->all();
});

it('stores flexible rows of known layouts with only their fields, from the editor or stored', function () {
    $values = Values::normalize($this->allowed, ['sections' => [
        'uuid-1' => ['type' => 'hero', 'data' => ['heading' => 'مرحباً', 'tone' => 'dark', 'text' => 'ليس هنا']],
        'uuid-2' => ['type' => 'gone', 'data' => ['heading' => 'x']],
        'uuid-3' => ['layout' => 'quote', 'values' => ['text' => 'اقتباس', 'nested' => [['a' => 1]]]],
        'uuid-4' => ['type' => 'Bad Key', 'data' => ['x' => 'y']],
        'uuid-5' => ['type' => 'hero', 'data' => ['heading' => '']],
        'uuid-6' => ['type' => 'hero', 'data' => 'oops'],
        'uuid-7' => 'oops',
    ]]);

    expect($values)->toBe(['sections' => [
        ['layout' => 'hero', 'values' => ['heading' => 'مرحباً', 'tone' => 'dark']],
        ['layout' => 'quote', 'values' => ['text' => 'اقتباس']],
    ]]);

    $many = array_fill(0, 60, ['type' => 'quote', 'data' => ['text' => 'س']]);
    expect(Values::normalize($this->allowed, ['sections' => $many])['sections'])->toHaveCount(50)
        ->and(Values::normalize($this->allowed, ['sections' => [['type' => 'gone', 'data' => []]]]))->toBe([])
        ->and(array_keys(Values::layouts($this->allowed['sections'])))->toBe(['hero', 'quote']);
});

it('labels layouts in the current language and converts stored rows for the editor', function () {
    app()->setLocale('en');
    expect(Values::layouts($this->allowed['sections'])['hero']['label'])->toBe('Hero')
        ->and(Values::layouts($this->allowed['sections'])['quote']['label'])->toBe('اقتباس');

    app()->setLocale('ar');
    expect(Values::layouts($this->allowed['sections'])['hero']['label'])->toBe('واجهة');

    expect(Values::toEditor($this->allowed, ['sections' => [['layout' => 'hero', 'values' => ['heading' => 'أ']]], 'location' => ['lat' => 1, 'lng' => 2, 'zoom' => 3]]))
        ->toBe(['sections' => [['type' => 'hero', 'data' => ['heading' => 'أ']]], 'location' => ['lat' => 1, 'lng' => 2, 'zoom' => 3]]);
});

it('stores a map point only when it is valid', function () {
    $map = fn (mixed $v) => Values::normalize($this->allowed, ['location' => $v])['location'] ?? null;

    expect($map(['lat' => '24.7136', 'lng' => '46.6753', 'zoom' => '12', 'label' => '  الرياض  ']))->toBe(['lat' => 24.7136, 'lng' => 46.6753, 'zoom' => 12, 'label' => 'الرياض'])
        ->and($map(['lat' => 21.4225, 'lng' => 39.8262]))->toBe(['lat' => 21.4225, 'lng' => 39.8262, 'zoom' => 15])
        ->and($map(['lat' => 0, 'lng' => 0, 'zoom' => 40, 'label' => '']))->toBe(['lat' => 0.0, 'lng' => 0.0, 'zoom' => 19])
        ->and($map(['lat' => 10, 'lng' => 10, 'zoom' => -3])['zoom'])->toBe(1)
        ->and($map(['lat' => 10, 'lng' => 10, 'label' => str_repeat('م', 200)])['label'])->toHaveLength(120)
        ->and($map(['lat' => 91, 'lng' => 10]))->toBeNull()
        ->and($map(['lat' => 10, 'lng' => -180.5]))->toBeNull()
        ->and($map(['lat' => 'north', 'lng' => 10]))->toBeNull()
        ->and($map(['lat' => '1e400', 'lng' => 10]))->toBeNull()
        ->and($map(['lat' => 10]))->toBeNull()
        ->and($map(['lat' => null, 'lng' => null, 'zoom' => 15]))->toBeNull()
        ->and($map('24.7,46.6'))->toBeNull();
});

it('drops flexible and map fields whose condition is not met', function () {
    $state = ['branch' => false, 'branch_map' => ['lat' => 1, 'lng' => 1], 'branch_sections' => [['type' => 'hero', 'data' => ['heading' => 'أ']]]];

    expect(Values::normalize($this->allowed, $state))->toBe(['branch' => false])
        ->and(Values::normalize($this->allowed, ['branch' => true] + $state))->toBe([
            'branch' => true,
            'branch_map' => ['lat' => 1.0, 'lng' => 1.0, 'zoom' => 15],
            'branch_sections' => [['layout' => 'hero', 'values' => ['heading' => 'أ']]],
        ])
        ->and(FormBuilder::field($this->allowed['branch_map']))->not->toBeNull()
        ->and(FormBuilder::field($this->allowed['branch_sections']))->not->toBeNull()
        ->and(FormBuilder::field(['name' => 'empty', 'type' => 'flexible', 'layouts' => []]))->toBeNull();
});

it('presents flexible rows with their layout and a map with OpenStreetMap addresses', function () {
    $shown = Values::present($this->allowed, [
        'sections' => [['layout' => 'hero', 'values' => ['heading' => 'مرحباً', 'tone' => 'dark']], ['layout' => 'removed', 'values' => ['heading' => 'x']], 'bad'],
        'location' => ['lat' => 24.7136, 'lng' => 46.6753, 'zoom' => 15, 'label' => 'الرياض'],
    ]);

    expect($shown['sections'])->toBe([['layout' => 'hero', 'heading' => 'مرحباً', 'tone' => 'dark', 'tone_label' => 'داكن']])
        ->and($shown['location'])->toMatchArray(['lat' => 24.7136, 'lng' => 46.6753, 'zoom' => 15, 'label' => 'الرياض'])
        ->and($shown['location']['url'])->toBe('https://www.openstreetmap.org/?mlat=24.7136&mlon=46.6753#map=15/24.7136/46.6753')
        ->and($shown['location']['embed_url'])->toStartWith('https://www.openstreetmap.org/export/embed.html?bbox=')
        ->and($shown['location']['embed_url'])->toEndWith('&layer=mapnik&marker=24.7136,46.6753');

    parse_str((string) parse_url($shown['location']['embed_url'], PHP_URL_QUERY), $query);
    [$west, $south, $east, $north] = array_map('floatval', explode(',', $query['bbox']));
    expect($west)->toBeLessThan(46.6753)->and($east)->toBeGreaterThan(46.6753)->and($south)->toBeLessThan(24.7136)->and($north)->toBeGreaterThan(24.7136)
        ->and($east - $west)->toBeLessThan(0.05);

    $wide = Values::presentMap(['lat' => 89.9, 'lng' => 179.9, 'zoom' => 1]);
    parse_str((string) parse_url($wide['embed_url'], PHP_URL_QUERY), $query);
    [$west, $south, $east, $north] = array_map('floatval', explode(',', $query['bbox']));
    expect($east)->toBeLessThanOrEqual(180.0)->and($north)->toBeLessThanOrEqual(90.0)->and($west)->toBeGreaterThanOrEqual(-180.0)
        ->and(Values::presentMap(['lat' => '"><script>', 'lng' => 1]))->toBeNull()
        ->and(FormBuilder::mapLink(24.7136, 46.6753, 15))->toBe($shown['location']['url'])
        ->and(FormBuilder::mapLink(null, null, null))->toBe('https://www.openstreetmap.org/');
});

it('saves flexible rows and a map from the editor, reloads them and shows them under the post', function () {
    FieldGroup::query()->create(['title' => 'الصفحة', 'locations' => ['post'], 'position' => 'main', 'show_on_frontend' => true, 'fields' => $this->fields]);
    ContentTypes::forget();
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(CreatePost::class)
        ->fillForm(['title' => 'مقهى', 'slug' => 'cafe', 'status' => Post::PUBLISHED, 'locale' => 'ar',
            'qalam_fields.sections' => [['type' => 'hero', 'data' => ['heading' => 'أهلاً بكم', 'tone' => 'light']], ['type' => 'quote', 'data' => ['text' => 'قهوة طيبة']]],
            'qalam_fields.location' => ['lat' => '24.7136', 'lng' => '46.6753', 'zoom' => 14, 'label' => 'فرع "العليا" <b>']])
        ->call('create')
        ->assertHasNoFormErrors();

    $post = Post::query()->where('slug', 'cafe')->firstOrFail();
    expect(Values::raw($post))->toBe([
        'sections' => [['layout' => 'hero', 'values' => ['heading' => 'أهلاً بكم', 'tone' => 'light']], ['layout' => 'quote', 'values' => ['text' => 'قهوة طيبة']]],
        'location' => ['lat' => 24.7136, 'lng' => 46.6753, 'zoom' => 14, 'label' => 'فرع "العليا" <b>'],
        'branch' => false,
    ]);

    $edit = Livewire::test(EditPost::class, ['record' => $post->getRouteKey()])
        ->assertFormSet(['qalam_fields.location.lat' => 24.7136, 'qalam_fields.location.zoom' => 14]);
    expect(array_values($edit->get('data.qalam_fields.sections')))->toBe([
        ['type' => 'hero', 'data' => ['heading' => 'أهلاً بكم', 'tone' => 'light']],
        ['type' => 'quote', 'data' => ['text' => 'قهوة طيبة']],
    ]);
    $edit->call('save')->assertHasNoFormErrors();
    Values::forget();
    expect(Values::raw($post)['sections'])->toHaveCount(2);

    $this->get(parse_url(ViewData::postUrl($post), PHP_URL_PATH))->assertOk()
        ->assertSee('class="qf-row qf-layout qf-layout-hero"', false)->assertSee('qf-layout-quote', false)
        ->assertSee('فاتح')->assertSee('قهوة طيبة')
        ->assertSee('src="https://www.openstreetmap.org/export/embed.html?bbox=', false)
        ->assertSee('&amp;layer=mapnik&amp;marker=24.7136,46.6753', false)
        ->assertSee('loading="lazy" referrerpolicy="no-referrer"', false)
        ->assertSee('title="فرع &quot;العليا&quot; &lt;b&gt;"', false)
        ->assertDontSee('فرع "العليا" <b>', false)
        ->assertSee('عرض خريطة أكبر');
});

it('rejects out of range coordinates and a half-filled point in the editor', function () {
    FieldGroup::query()->create(['title' => 'الصفحة', 'locations' => ['post'], 'position' => 'main', 'fields' => $this->fields]);
    ContentTypes::forget();
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(CreatePost::class)
        ->fillForm(['title' => 'مقهى', 'status' => Post::DRAFT, 'locale' => 'ar', 'qalam_fields.location' => ['lat' => 95, 'lng' => '', 'zoom' => 25]])
        ->call('create')
        ->assertHasFormErrors(['qalam_fields.location.lat', 'qalam_fields.location.lng', 'qalam_fields.location.zoom']);

    Livewire::test(CreatePost::class)
        ->fillForm(['title' => 'مقهى', 'slug' => 'no-map', 'status' => Post::DRAFT, 'locale' => 'ar', 'qalam_fields.location' => ['lat' => '', 'lng' => '', 'zoom' => 15]])
        ->call('create')
        ->assertHasNoFormErrors();
    expect(Values::raw(Post::query()->where('slug', 'no-map')->firstOrFail()))->toBe(['branch' => false]);
});

it('defines flexible layouts in the field group editor and on site options', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    $layout = fn (string $key) => ['key' => $key, 'label' => ['ar' => 'واجهة', 'en' => ''], 'subfields' => [['label' => 'العنوان', 'name' => 'heading', 'type' => 'text']]];
    $form = fn (array $layouts) => ['title' => 'الرئيسية', 'locations' => [ContentTypes::OPTIONS], 'position' => 'main', 'sort' => 0, 'is_active' => true,
        'fields' => [['label' => 'الأقسام', 'name' => 'blocks', 'type' => 'flexible', 'width' => 'full', 'layouts' => $layouts], ['label' => 'الموقع', 'name' => 'place', 'type' => 'map', 'width' => 'full']]];

    Livewire::test(CreateFieldGroup::class)->fillForm($form([$layout('hero'), $layout('hero')]))->call('create')->assertHasFormErrors(['fields.0.layouts']);
    Livewire::test(CreateFieldGroup::class)->fillForm($form([$layout('Hero Block')]))->call('create')->assertHasFormErrors(['fields.0.layouts.0.key']);
    Livewire::test(CreateFieldGroup::class)->fillForm($form([$layout('hero')]))->call('create')->assertHasNoFormErrors();

    $group = FieldGroup::query()->firstOrFail();
    expect($group->fields[0]['layouts'][0])->toMatchArray(['key' => 'hero', 'label' => ['ar' => 'واجهة', 'en' => null]]);
    ContentTypes::forget();

    Options::store(['blocks' => [['layout' => 'hero', 'values' => ['heading' => 'مرحباً']]], 'place' => ['lat' => 21.5, 'lng' => 39.2]]);
    $page = Livewire::test(SiteOptions::class);
    expect(array_values($page->get('data.blocks')))->toBe([['type' => 'hero', 'data' => ['heading' => 'مرحباً']]]);
    $page->call('save')->assertHasNoErrors();

    Options::forget();
    expect(Options::raw()['blocks'])->toBe([['layout' => 'hero', 'values' => ['heading' => 'مرحباً']]])
        ->and(Options::forTheme()['blocks'][0])->toBe(['layout' => 'hero', 'heading' => 'مرحباً'])
        ->and(Options::forTheme()['place']['embed_url'])->toContain('marker=21.5,39.2');
});
