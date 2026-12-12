<?php

use App\Content\ContentTypes;
use App\Content\Models\FieldGroup;
use App\Content\Options;
use App\Content\Values;
use App\Filament\Pages\Content\SiteOptions;
use App\Filament\Resources\Posts\Pages\CreatePost;
use App\Models\Media;
use App\Models\Post;
use App\Models\User;
use App\Plugins\Hooks;
use Livewire\Livewire;

beforeEach(function () {
    ContentTypes::forget();
    Values::forget();
    Options::forget();
    $media = fn (string $name, string $mime) => Media::query()->create(['disk' => 'uploads', 'path' => '2026/12/'.$name, 'filename' => $name, 'original_name' => $name, 'mime' => $mime, 'size' => 2048]);
    $this->a = $media('a.jpg', 'image/jpeg');
    $this->b = $media('b.jpg', 'image/jpeg');
    $this->pdf = $media('menu.pdf', 'application/pdf');
    $this->fields = [
        ['label' => 'المعرض', 'name' => 'photos', 'type' => 'gallery'],
        ['label' => 'الكتيب', 'name' => 'brochure', 'type' => 'file'],
        ['label' => 'الوصف', 'name' => 'about', 'type' => 'richtext'],
        ['label' => 'الحجز', 'name' => 'booking', 'type' => 'link'],
        ['label' => 'يفتح', 'name' => 'opens', 'type' => 'time'],
    ];
});

it('stores each new field type in a safe shape', function () {
    $allowed = collect($this->fields)->keyBy('name')->all();

    $values = Values::normalize($allowed, [
        'photos' => [(string) $this->b->id, $this->a->id, $this->b->id, 'x'],
        'brochure' => (string) $this->pdf->id,
        'about' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'مرحباً']]]]],
        'booking' => ['url' => 'https://book.example.com/', 'text' => 'احجز'],
        'opens' => '09:30:00',
        'unknown' => 'x',
    ]);

    expect($values)->toBe([
        'photos' => [$this->b->id, $this->a->id],
        'brochure' => $this->pdf->id,
        'about' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'مرحباً']]]]],
        'booking' => ['url' => 'https://book.example.com/', 'text' => 'احجز'],
        'opens' => '09:30',
    ]);

    expect(Values::normalize($allowed, ['booking' => ['url' => 'javascript:alert(1)'], 'opens' => '25:00', 'photos' => []]))->toBe([])
        ->and(Values::normalize($allowed, ['booking' => ['url' => '//evil.example.com']]))->toBe([])
        ->and(Values::normalize($allowed, ['booking' => ['url' => '/contact']]))->toBe(['booking' => ['url' => '/contact', 'text' => '']]);

    $shown = Values::present($allowed, $values, 'ar');
    expect(array_column($shown['photos'], 'alt'))->toHaveCount(2)
        ->and($shown['photos'][0]['url'])->toContain('b.jpg')
        ->and($shown['brochure'])->toMatchArray(['name' => 'menu.pdf', 'type' => 'application/pdf', 'size' => 2048])
        ->and($shown['about'])->toContain('مرحباً')->toContain('<p')
        ->and($shown['booking']['text'])->toBe('احجز');
});

it('saves the new types from the post editor and shows them under the post', function () {
    FieldGroup::query()->create(['title' => 'تفاصيل', 'locations' => ['post'], 'position' => 'main', 'show_on_frontend' => true, 'fields' => $this->fields]);
    ContentTypes::forget();
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(CreatePost::class)
        ->fillForm(['title' => 'مطعم', 'slug' => 'restaurant', 'status' => Post::PUBLISHED, 'locale' => 'ar',
            'qalam_fields.photos' => [$this->a->id, $this->b->id], 'qalam_fields.brochure' => $this->pdf->id,
            'qalam_fields.booking' => ['url' => 'https://book.example.com', 'text' => 'احجز طاولة'], 'qalam_fields.opens' => '09:00'])
        ->call('create')
        ->assertHasNoFormErrors();

    $post = Post::query()->where('slug', 'restaurant')->firstOrFail();
    expect(Values::raw($post))->toMatchArray(['photos' => [$this->a->id, $this->b->id], 'brochure' => $this->pdf->id, 'opens' => '09:00']);

    $this->get(parse_url(\App\Themes\ViewData::postUrl($post), PHP_URL_PATH))->assertOk()
        ->assertSee('class="qf-gallery"', false)->assertSee('menu.pdf')->assertSee('احجز طاولة')->assertSee('href="https://book.example.com"', false);
});

it('keeps site options on their own page and gives themes an options variable', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    expect(SiteOptions::canAccess())->toBeFalse()
        ->and(Hooks::applyFilters('theme.context', ['site' => []])['options'])->toBe([]);

    FieldGroup::query()->create(['title' => 'التواصل', 'locations' => [ContentTypes::OPTIONS], 'position' => 'main', 'fields' => [
        ['label' => 'الهاتف', 'name' => 'phone', 'type' => 'text'],
        ['label' => 'الشعار البديل', 'name' => 'badge', 'type' => 'image'],
        ['label' => 'تويتر', 'name' => 'x_link', 'type' => 'link'],
    ]]);
    ContentTypes::forget();
    expect(SiteOptions::canAccess())->toBeTrue()
        ->and(ContentTypes::locations())->toHaveKey(ContentTypes::OPTIONS);

    Livewire::test(SiteOptions::class)
        ->fillForm(['phone' => '920000000', 'badge' => $this->a->id, 'x_link' => ['url' => 'https://x.com/qalam', 'text' => '']])
        ->call('save')
        ->assertHasNoErrors();

    expect(Options::raw())->toMatchArray(['phone' => '920000000', 'badge' => $this->a->id]);
    Options::forget();
    $context = Hooks::applyFilters('theme.context', ['site' => []]);
    expect($context['options']['phone'])->toBe('920000000')
        ->and($context['options']['badge']['url'])->toContain('a.jpg')
        ->and($context['options']['x_link']['url'])->toBe('https://x.com/qalam');

    $this->actingAs(User::factory()->role('author')->create());
    expect(SiteOptions::canAccess())->toBeFalse();
});

it('strips unsafe links from rich text and refuses links that leave the site through a backslash', function () {
    $allowed = collect($this->fields)->keyBy('name')->all();
    $doc = ['type' => 'doc', 'content' => [
        ['type' => 'paragraph', 'content' => [
            ['type' => 'text', 'text' => 'اضغط', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'javascript:alert(1)']], ['type' => 'bold']]],
            ['type' => 'text', 'text' => 'آمن', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'https://example.com']]]],
        ]],
        ['type' => 'image', 'attrs' => ['src' => 'data:text/html;base64,PHNjcmlwdD4=']],
    ]];

    $clean = Values::normalize($allowed, ['about' => $doc])['about'];
    expect(json_encode($clean, JSON_UNESCAPED_SLASHES))->not->toContain('javascript')->not->toContain('data:text')->toContain('https://example.com')->toContain('bold')
        ->and(Values::present($allowed, ['about' => $clean])['about'])->not->toContain('javascript');

    expect(Values::normalize($allowed, ['booking' => ['url' => '/\evil.example.com']]))->toBe([]);
});
