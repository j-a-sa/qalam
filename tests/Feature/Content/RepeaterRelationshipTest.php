<?php

use App\Content\ContentTypes;
use App\Content\FormBuilder;
use App\Content\Models\FieldGroup;
use App\Content\Values;
use App\Filament\Resources\Posts\Pages\CreatePost;
use App\Models\Post;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    ContentTypes::forget();
    Values::forget();
    $this->fields = [
        ['label' => 'الفريق', 'name' => 'team', 'type' => 'repeater', 'subfields' => [
            ['label' => 'الاسم', 'name' => 'name', 'type' => 'text'],
            ['label' => 'الدور', 'name' => 'role', 'type' => 'select', 'options' => "chef|طاهٍ\nwaiter|نادل"],
            ['label' => 'خطير', 'name' => 'bad', 'type' => 'repeater'],
        ]],
        ['label' => 'مقالات ذات صلة', 'name' => 'related', 'type' => 'relationship', 'post_types' => ['post'], 'multiple' => true],
        ['label' => 'الصفحة الرئيسية', 'name' => 'home', 'type' => 'relationship', 'post_types' => ['page']],
        ['label' => 'يوجد توصيل', 'name' => 'delivery', 'type' => 'checkbox'],
        ['label' => 'رسوم التوصيل', 'name' => 'fee', 'type' => 'number', 'show_when_field' => 'delivery', 'show_when_value' => '1'],
        ['label' => 'النوع', 'name' => 'kind', 'type' => 'select', 'options' => "cafe|مقهى\nrest|مطعم"],
        ['label' => 'عدد الطاولات', 'name' => 'tables', 'type' => 'number', 'show_when_field' => 'kind', 'show_when_value' => 'rest'],
    ];
    $this->allowed = collect($this->fields)->keyBy('name')->all();
});

it('stores repeater rows and linked posts in a safe shape', function () {
    $a = Post::factory()->published()->create(['type' => 'post', 'title' => 'أ']);
    $b = Post::factory()->published()->create(['type' => 'post', 'title' => 'ب']);
    $page = Post::factory()->published()->create(['type' => 'page', 'title' => 'الرئيسية']);

    $values = Values::normalize($this->allowed, [
        'team' => ['x1' => ['name' => 'سارة', 'role' => 'chef', 'bad' => [['x' => 1]], 'extra' => 'no'], 'x2' => ['name' => ''], 'x3' => 'oops'],
        'related' => [$b->id, $page->id, 999999, $a->id, $b->id],
        'home' => [$a->id],
    ]);

    expect($values['team'])->toBe([['name' => 'سارة', 'role' => 'chef']])
        ->and($values['related'])->toBe([$b->id, $a->id])
        ->and($values)->not->toHaveKey('home');

    $shown = Values::present($this->allowed, $values + ['home' => $page->id]);
    expect($shown['team'][0])->toMatchArray(['name' => 'سارة', 'role' => 'chef', 'role_label' => 'طاهٍ'])
        ->and(array_column($shown['related'], 'title'))->toBe(['ب', 'أ'])
        ->and($shown['home']['title'])->toBe('الرئيسية');
});

it('drops fields whose condition is not met', function () {
    expect(Values::normalize($this->allowed, ['delivery' => false, 'fee' => 15, 'kind' => 'cafe', 'tables' => 8]))->toBe(['delivery' => false, 'kind' => 'cafe'])
        ->and(Values::normalize($this->allowed, ['delivery' => true, 'fee' => 15, 'kind' => 'rest', 'tables' => 8]))->toBe(['delivery' => true, 'fee' => 15, 'kind' => 'rest', 'tables' => 8])
        ->and(FormBuilder::conditionMet(['show_when_field' => 'kind'], fn () => null))->toBeFalse()
        ->and(FormBuilder::conditionMet(['show_when_field' => 'kind'], fn () => 'cafe'))->toBeTrue()
        ->and(FormBuilder::conditionMet([], fn () => null))->toBeTrue();
});

it('saves repeater rows and linked posts from the editor and shows them under the post', function () {
    $linked = Post::factory()->published()->create(['type' => 'post', 'title' => 'وصفة الكبسة', 'slug' => 'kabsa']);
    FieldGroup::query()->create(['title' => 'تفاصيل', 'locations' => ['post'], 'position' => 'main', 'show_on_frontend' => true, 'fields' => $this->fields]);
    ContentTypes::forget();
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(CreatePost::class)
        ->fillForm(['title' => 'مطعم', 'slug' => 'restaurant', 'status' => Post::PUBLISHED, 'locale' => 'ar',
            'qalam_fields.team' => [['name' => 'سارة', 'role' => 'chef']], 'qalam_fields.related' => [$linked->id],
            'qalam_fields.delivery' => true, 'qalam_fields.fee' => 10])
        ->call('create')
        ->assertHasNoFormErrors();

    $post = Post::query()->where('slug', 'restaurant')->firstOrFail();
    expect(Values::raw($post))->toMatchArray(['team' => [['name' => 'سارة', 'role' => 'chef']], 'related' => [$linked->id], 'fee' => 10]);

    $this->get(parse_url(\App\Themes\ViewData::postUrl($post), PHP_URL_PATH))->assertOk()
        ->assertSee('class="qf-row"', false)->assertSee('طاهٍ')->assertSee('وصفة الكبسة')->assertSee(\App\Themes\ViewData::postUrl($linked), false);
});
