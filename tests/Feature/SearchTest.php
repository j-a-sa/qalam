<?php

use App\Core\Arabic\ArabicText;
use App\Core\Cache\PageCache;
use App\Filament\Pages\Content\SearchSettings;
use App\Filament\Resources\Posts\PostResource;
use App\Models\Category;
use App\Models\Post;
use App\Models\User;
use App\Plugins\Hooks;
use App\Search\Analyzer;
use App\Search\ArabicStemmer;
use App\Search\Highlighter;
use App\Search\Reindexer;
use App\Search\SearchEngines;
use App\Search\SearchService;
use App\Search\TntIndex;
use App\Search\Vocabulary;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Crypt;
use Livewire\Livewire;

beforeEach(function () {
    app(PageCache::class)->flush();
});

afterEach(function () {
    Reindexer::cancel();
    app(TntIndex::class)->drop();
    app(PageCache::class)->flush();
});

function searchPost(string $title, array $attributes = []): Post
{
    return Post::factory()->published()->create(['title' => $title] + $attributes);
}

function searchIds(string $query, array $filters = []): array
{
    return app(SearchService::class)->rankedIds(Analyzer::queryTerms($query), $filters);
}

it('normalizes Arabic letter forms, marks and digits', function () {
    expect(ArabicText::normalize('إِسْلامِيَّة'))->toBe('اسلاميه')
        ->and(ArabicText::normalize('مـــدرسة'))->toBe('مدرسه')
        ->and(ArabicText::normalize('مستشفى'))->toBe('مستشفي')
        ->and(ArabicText::normalize('٢٠٢٦'))->toBe('2026')
        ->and(ArabicText::normalize("كتا\u{200F}ب"))->toBe('كتاب')
        ->and(ArabicText::normalize('کتاب'))->toBe('كتاب');
});

it('stems one Arabic prefix and one suffix while three letters remain', function () {
    expect(ArabicStemmer::stem('الكتاب'))->toBe('كتاب')
        ->and(ArabicStemmer::stem('والكتاب'))->toBe('كتاب')
        ->and(ArabicStemmer::stem('بالمدرسه'))->toBe('مدرسه')
        ->and(ArabicStemmer::stem('للطلاب'))->toBe('طلاب')
        ->and(ArabicStemmer::stem('المعلمون'))->toBe('معلم')
        ->and(ArabicStemmer::stem('مسلمات'))->toBe('مسلم')
        ->and(ArabicStemmer::stem('كتابها'))->toBe('كتاب')
        ->and(ArabicStemmer::stem('الها'))->toBe('الها')
        ->and(ArabicStemmer::stem('وزير'))->toBe('وزير');
});

it('builds query and index terms the same way', function () {
    expect(Analyzer::queryTerms('الكُتُبُ والكتب'))->toBe(['كتب'])
        ->and(Analyzer::indexTerms('وكتب'))->toContain('وكتب', 'كتب')
        ->and(Analyzer::indexString('المدرسة الكبيرة'))->toBe(' مدرسه كبيره ')
        ->and(Analyzer::distance('مدرسه', 'مدرصه'))->toBe(1)
        ->and(Analyzer::allowedTypos('كتب'))->toBe(0)
        ->and(Analyzer::allowedTypos('مدرسه'))->toBe(1)
        ->and(Analyzer::allowedTypos('الاقتصاديه'))->toBe(2);
});

it('highlights matched words in an escaped snippet', function () {
    $snippet = Highlighter::snippet('قرأت <b>الكتب</b> الجديدة في المكتبة', ['كتب']);

    expect($snippet)->toContain('<mark>')
        ->and($snippet)->toContain('الكتب')
        ->and($snippet)->toContain('&lt;b&gt;')
        ->and(Highlighter::snippet('لا شيء هنا', ['كتب']))->toBeNull();
});

it('stores a padded stemmed index on save', function () {
    $post = searchPost('المدرسة الكبيرة');

    expect($post->fresh()->search_index)->toContain(' مدرسه ')->toContain(' كبيره ');
});

it('finds Arabic spelling variants and word forms from the database index', function () {
    $post = searchPost('المدرسة الجديدة');
    searchPost('خبر آخر');

    expect(searchIds('مدرسه'))->toBe([$post->id])
        ->and(searchIds('بالمدرسة'))->toBe([$post->id])
        ->and(searchIds('مدر'))->toBe([$post->id])
        ->and(searchIds('جامعة'))->toBe([]);
});

it('ranks title matches above content matches and prefers posts with every word', function () {
    $inContent = searchPost('خبر', ['excerpt' => 'تقرير عن الاقتصاد العالمي']);
    $inTitle = searchPost('الاقتصاد اليوم');
    $both = searchPost('الاقتصاد العالمي');

    $single = searchIds('الاقتصاد');

    expect($single)->toHaveCount(3)
        ->and(array_slice($single, 0, 2))->toEqualCanonicalizing([$both->id, $inTitle->id])
        ->and($single[2])->toBe($inContent->id)
        ->and(searchIds('الاقتصاد العالمي'))->toBe([$both->id, $inContent->id]);
});

it('filters results by type, category, language and date', function () {
    app(\App\Core\Settings\Settings::class)->set('languages.enabled', ['ar', 'en']);
    $category = Category::create(['name' => 'أخبار', 'slug' => 'news', 'locale' => 'ar']);
    $old = searchPost('مؤتمر قديم', ['published_at' => now()->subYear()]);
    $new = searchPost('مؤتمر جديد');
    $new->categories()->attach($category);
    $page = Post::factory()->page()->published()->create(['title' => 'مؤتمر الصفحة']);
    $english = searchPost('مؤتمر English', ['locale' => 'en']);

    expect(searchIds('مؤتمر', ['category' => 'news']))->toBe([$new->id])
        ->and(searchIds('مؤتمر', ['type' => Post::TYPE_PAGE]))->toBe([$page->id])
        ->and(searchIds('مؤتمر', ['from' => now()->subMonth()->toDateString(), 'locale' => 'ar']))->not->toContain($old->id)->not->toContain($english->id)
        ->and(searchIds('مؤتمر', ['to' => now()->subMonths(6)->toDateString()]))->toBe([$old->id]);
});

it('never finds drafts or posts hidden by frontend.search_query', function () {
    $visible = searchPost('برنامج تدريبي');
    $hidden = searchPost('برنامج للأعضاء');
    Post::factory()->create(['title' => 'برنامج مسودة']);

    Hooks::filter('frontend.search_query', fn (Builder $query) => $query->where('posts.id', '!=', $hidden->id));

    expect(searchIds('برنامج'))->toBe([$visible->id]);

    $this->get('/search?q='.urlencode('برنامج'))->assertOk()->assertSee('برنامج تدريبي')->assertDontSee('برنامج للأعضاء')->assertDontSee('برنامج مسودة');
});

it('finds nothing when the restriction hook fails', function () {
    searchPost('برنامج تدريبي');
    Hooks::registry()->withOwner('broken-plugin', fn () => Hooks::filter('frontend.search_query', fn () => throw new RuntimeException('boom')));

    expect(searchIds('برنامج'))->toBe([]);
});

it('suggests a correction only when it finds something visible', function () {
    searchPost('الاقتصاد الرقمي');
    $hidden = searchPost('الفلسفه الحديثه');
    Hooks::filter('frontend.search_query', fn (Builder $query) => $query->where('posts.id', '!=', $hidden->id));

    expect(Vocabulary::knows('الاقتصاد'))->toBeTrue()
        ->and(app(SearchService::class)->suggest('الاقتصاط'))->toBe('الاقتصاد')
        ->and(app(SearchService::class)->suggest('الفلصفه'))->toBeNull();

    $this->get('/search?q='.urlencode('الاقتصاط'))->assertOk()->assertSee('الاقتصاد')->assertSee('q-search__suggestion', false);
});

it('shows highlighted snippets and filters on the search page', function () {
    $category = Category::create(['name' => 'تقنية', 'slug' => 'tech', 'locale' => 'ar']);
    searchPost('مقالة', ['excerpt' => 'شرح عن الحاسوب الحديث'])->categories()->attach($category);

    $this->get('/search?q='.urlencode('الحاسوب'))->assertOk()
        ->assertSee('<mark>الحاسوب</mark>', false)
        ->assertSee('q-search-filters', false)
        ->assertSee('value="tech"', false);

    $this->get('/search?q='.urlencode('الحاسوب').'&page=5')->assertNotFound();
});

it('rebuilds the index in batches and switches to TNTSearch when it is ready', function () {
    expect(SearchEngines::active())->toBe(SearchEngines::TNTSEARCH)
        ->and(Reindexer::ready(SearchEngines::TNTSEARCH))->toBeFalse();

    $posts = collect(range(1, 5))->map(fn (int $i) => searchPost('المكتبة العامة '.$i));
    $fired = [];
    Hooks::action('search.reindex.finished', function (array $engines, int $count) use (&$fired) {
        $fired = [$engines, $count];
    });

    Reindexer::start();
    $state = Reindexer::step(2, 0);

    expect($state['done'])->toBe(2)->and(Reindexer::running())->toBeTrue();

    while (Reindexer::step(2, 0) !== null) {
    }

    expect(Reindexer::running())->toBeFalse()
        ->and(Reindexer::ready(SearchEngines::TNTSEARCH))->toBeTrue()
        ->and(Reindexer::ready(SearchEngines::DATABASE))->toBeTrue()
        ->and($fired)->toBe([[SearchEngines::DATABASE, SearchEngines::TNTSEARCH], 5])
        ->and(app(TntIndex::class)->exists())->toBeTrue()
        ->and(searchIds('مكتبه'))->toHaveCount(5)
        ->and(searchIds('المكتبه العامه 3')[0])->toBe($posts[2]->id);
});

it('forgives typos with TNTSearch and keeps the index in sync on save', function () {
    $post = searchPost('الجامعة الإسلامية');
    Reindexer::run();

    expect(searchIds('الجامعه الاسلامييه'))->toBe([$post->id])
        ->and(searchIds('جامعت'))->toBe([$post->id]);

    $later = searchPost('الجامعة التقنية');
    expect(searchIds('التقنيه'))->toBe([$later->id]);

    $later->delete();
    expect(searchIds('التقنيه'))->toBe([]);
});

it('rebuilds from the command line', function () {
    searchPost('السيارات الكهربائية');

    $this->artisan('qalam:search:reindex', ['--json' => true, '--lang' => 'en'])->assertSuccessful();

    expect(Reindexer::ready(SearchEngines::active()))->toBeTrue();
});

it('lets the scheduler start and continue a rebuild', function () {
    searchPost('القهوة العربية');

    expect(Reindexer::needed())->toBeTrue();
    Reindexer::tick(5);

    expect(Reindexer::needed())->toBeFalse();
});

it('picks Meilisearch when an address is configured and keeps the key encrypted', function () {
    $admin = User::factory()->role('admin')->create();

    Livewire::actingAs($admin)->test(SearchSettings::class)
        ->set('data.engine', SearchEngines::DATABASE)
        ->call('save')
        ->assertHasNoErrors();

    expect(SearchEngines::active())->toBe(SearchEngines::DATABASE);

    Livewire::actingAs($admin)->test(SearchSettings::class)
        ->set('data.engine', SearchEngines::MEILISEARCH)
        ->set('data.meilisearch_host', 'http://127.0.0.1:1')
        ->set('data.meilisearch_key', 'dummy-test-key-0001')
        ->call('save')
        ->assertHasNoErrors();

    $stored = qalam_setting('search.meilisearch_key');

    expect(SearchEngines::active())->toBe(SearchEngines::MEILISEARCH)
        ->and($stored)->not->toBe('dummy-test-key-0001')
        ->and(Crypt::decryptString($stored))->toBe('dummy-test-key-0001')
        ->and(SearchEngines::meilisearchKey())->toBe('dummy-test-key-0001')
        ->and(Reindexer::ready(SearchEngines::MEILISEARCH))->toBeFalse();

    $post = searchPost('الطاقة المتجددة');
    expect(searchIds('الطاقه'))->toBe([$post->id]);
});

it('rebuilds from the Search settings page and is limited to site managers', function () {
    searchPost('الرياضة');
    $admin = User::factory()->role('admin')->create();

    $this->actingAs($admin)->get(SearchSettings::getUrl())->assertOk()->assertSee(__('search.rebuild'));

    Livewire::actingAs($admin)->test(SearchSettings::class)->call('rebuild')->assertSet('rebuilding', false);
    expect(Reindexer::needed())->toBeFalse();

    $this->actingAs(User::factory()->role('editor')->create());
    expect(SearchSettings::canAccess())->toBeFalse();
});

it('searches drafts in the dashboard with the same analyzer', function () {
    $admin = User::factory()->role('admin')->create();
    $draft = Post::factory()->create(['title' => 'المسودة الاقتصادية', 'author_id' => $admin->id]);
    $this->actingAs($admin);

    $results = PostResource::getGlobalSearchResults('اقتصاديه');

    expect($results)->toHaveCount(1)
        ->and((string) $results->first()->title)->toBe('المسودة الاقتصادية')
        ->and(app(SearchService::class)->adminIds('مسوده'))->toBe([$draft->id]);
});
