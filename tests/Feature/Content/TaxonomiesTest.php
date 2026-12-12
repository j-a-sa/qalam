<?php

use App\Content\ContentTypes;
use App\Content\Models\ContentType;
use App\Content\Models\FieldGroup;
use App\Content\Models\FieldValue;
use App\Content\Models\Taxonomy;
use App\Content\Models\Term;
use App\Content\Taxonomies;
use App\Content\Values;
use App\Filament\Resources\Content\Entries\Pages\CreateEntry;
use App\Filament\Resources\Content\Entries\Pages\EditEntry;
use App\Filament\Resources\Content\Taxonomies\Pages\CreateTaxonomy;
use App\Filament\Resources\Content\Taxonomies\TaxonomyResource;
use App\Filament\Resources\Content\Types\Pages\CreateContentType;
use App\Models\Post;
use App\Models\User;
use App\Plugins\Hooks;
use App\Themes\ViewData;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    ContentTypes::forget();
    Values::forget();
    Taxonomies::forget();

    ContentType::query()->create(['name' => 'عقار', 'plural' => 'العقارات', 'slug' => 'properties', 'per_page' => 12]);
    ContentType::query()->create(['name' => 'مشروع', 'plural' => 'المشاريع', 'slug' => 'projects', 'per_page' => 12]);
    $this->admin = User::factory()->role('admin')->create();
});

function qfCity(): Taxonomy
{
    $city = Taxonomy::query()->create(['name' => 'مدينة', 'plural' => 'المدن', 'slug' => 'city', 'types' => ['properties']]);
    Term::query()->create(['taxonomy_id' => $city->id, 'name' => 'الرياض', 'slug' => 'riyadh']);
    Term::query()->create(['taxonomy_id' => $city->id, 'name' => 'جدة', 'slug' => 'jeddah']);

    return $city;
}

it('creates a taxonomy with terms and checks its slug', function () {
    $this->actingAs($this->admin);

    Livewire::test(CreateTaxonomy::class)
        ->fillForm(['name' => 'نوع', 'plural' => 'الأنواع', 'slug' => 'properties', 'types' => ['properties']])
        ->call('create')
        ->assertHasFormErrors(['slug']);

    Livewire::test(CreateTaxonomy::class)
        ->fillForm(['name' => 'مدينة', 'plural' => 'المدن', 'slug' => 'city', 'types' => ['properties'], 'sort' => 0, 'terms' => [
            ['name' => 'الرياض', 'slug' => 'riyadh', 'description' => null],
            ['name' => 'المدينة المنورة', 'slug' => '', 'description' => null],
        ]])
        ->call('create')
        ->assertHasNoFormErrors();

    $city = Taxonomy::query()->where('slug', 'city')->firstOrFail();
    expect($city->terms->pluck('slug')->all())->toContain('riyadh')->toHaveCount(2)
        ->and($city->terms->firstWhere('name', 'المدينة المنورة')->slug)->not->toBe('');

    Livewire::test(CreateContentType::class)
        ->fillForm(['name' => 'مدينة', 'plural' => 'المدن', 'slug' => 'city'])
        ->call('create')
        ->assertHasFormErrors(['slug']);
});

it('files entries under terms from the entry sidebar, only for taxonomies of their type', function () {
    $city = qfCity();
    $riyadh = Term::query()->where('slug', 'riyadh')->first();
    $other = Taxonomy::query()->create(['name' => 'مرحلة', 'plural' => 'المراحل', 'slug' => 'stage', 'types' => ['projects']]);
    $stage = Term::query()->create(['taxonomy_id' => $other->id, 'name' => 'تخطيط']);
    $this->actingAs($this->admin);

    Livewire::withQueryParams(['type' => 'properties'])->test(CreateEntry::class)
        ->fillForm(['title' => 'فيلا الياسمين', 'status' => Post::PUBLISHED, 'locale' => 'ar', 'qalam_terms.'.$city->id => [$riyadh->id], 'qalam_terms.'.$other->id => [$stage->id]])
        ->call('create')
        ->assertHasNoFormErrors();

    $post = Post::query()->where('title', 'فيلا الياسمين')->firstOrFail();
    expect(DB::table('qalam_term_post')->where('post_id', $post->id)->pluck('term_id')->all())->toBe([$riyadh->id]);

    Livewire::test(EditEntry::class, ['record' => $post->getRouteKey()])
        ->assertFormSet(['qalam_terms.'.$city->id => [$riyadh->id]])
        ->fillForm(['qalam_terms.'.$city->id => []])
        ->call('save')
        ->assertHasNoFormErrors();
    expect(DB::table('qalam_term_post')->where('post_id', $post->id)->count())->toBe(0);
});

it('shows terms in themes, serves term archives and lists them in the sitemap', function () {
    $city = qfCity();
    $riyadh = Term::query()->where('slug', 'riyadh')->first();
    $villa = Post::factory()->published()->create(['type' => 'properties', 'title' => 'فيلا الياسمين', 'slug' => 'villa', 'locale' => 'ar']);
    $flat = Post::factory()->published()->create(['type' => 'properties', 'title' => 'شقة الملقا', 'slug' => 'flat', 'locale' => 'ar']);
    $draft = Post::factory()->create(['type' => 'properties', 'title' => 'مسودة سرية', 'slug' => 'secret', 'status' => Post::DRAFT]);
    Taxonomies::sync($villa, [(string) $city->id => [$riyadh->id]]);
    Taxonomies::sync($draft, [(string) $city->id => [$riyadh->id]]);

    $data = ViewData::post($villa);
    expect($data['terms']['city']['name'])->toBe('المدن')
        ->and($data['terms']['city']['items'][0])->toMatchArray(['name' => 'الرياض', 'slug' => 'riyadh', 'url' => url('/city/riyadh')]);

    $this->get('/city/riyadh')->assertOk()->assertSee('الرياض')->assertSee('فيلا الياسمين')->assertDontSee('شقة الملقا')->assertDontSee('مسودة سرية');
    $this->get('/city/missing')->assertNotFound();
    $this->get('/city/jeddah')->assertOk()->assertDontSee('فيلا الياسمين');

    $this->get('/sitemap.xml')->assertOk()->assertSee(url('/city/riyadh'), false)->assertDontSee(url('/city/jeddah'), false);
});

it('copies field values and terms when an entry is duplicated', function () {
    $city = qfCity();
    $riyadh = Term::query()->where('slug', 'riyadh')->first();
    FieldGroup::query()->create(['title' => 'التفاصيل', 'locations' => ['properties'], 'position' => 'main', 'fields' => [['label' => 'السعر', 'name' => 'price', 'type' => 'text']]]);
    ContentTypes::forget();
    $original = Post::factory()->published()->create(['type' => 'properties', 'title' => 'فيلا', 'slug' => 'villa']);
    FieldValue::query()->create(['post_id' => $original->id, 'values' => ['price' => '1200000']]);
    Taxonomies::sync($original, [(string) $city->id => [$riyadh->id]]);
    $copy = Post::factory()->create(['type' => 'properties', 'title' => 'فيلا (نسخة)']);

    Hooks::doAction('post.duplicated', $copy, $original);
    Values::forget();

    expect(Values::raw($copy))->toBe(['price' => '1200000'])
        ->and(Taxonomies::selected($copy))->toBe([(string) $city->id => [$riyadh->id]]);
});

it('keeps taxonomies away from staff who cannot manage settings', function () {
    $this->actingAs(User::factory()->role('editor')->create());
    expect(TaxonomyResource::canViewAny())->toBeFalse();

    $this->actingAs($this->admin);
    expect(TaxonomyResource::canViewAny())->toBeTrue();
});
