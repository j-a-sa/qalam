<?php

use App\Filament\Resources\Posts\Pages\CreatePost;
use App\Filament\Resources\Posts\Pages\EditPost;
use App\Models\Post;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use QalamSeo\Analysis\AnalysisPanel;
use QalamSeo\Analysis\Analyzer;
use QalamSeo\Analysis\PostAnalysis;
use QalamSeo\Models\PostSeo;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-seo'))->toBe([]);
    app()->setLocale('en');
});

function seoChecks(array $result, string $group = 'seo'): array
{
    return collect($result[$group]['checks'])->mapWithKeys(fn (array $c) => [$c['id'] => $c['rating']])->all();
}

function seoMessage(array $result, string $id, string $group = 'seo'): string
{
    return collect($result[$group]['checks'])->firstWhere('id', $id)['message'];
}

function filler(int $words, string $word = 'garden'): string
{
    return trim(str_repeat($word.' ', $words));
}

function analyse(array $input): array
{
    return (new Analyzer)->analyze(
        $input['title'] ?? '',
        $input['description'] ?? '',
        $input['slug'] ?? '',
        $input['html'] ?? '',
        $input['keyphrase'] ?? '',
        $input['locale'] ?? 'en',
        $input['taken'] ?? false,
    );
}

it('passes every keyphrase check for a well optimised English post', function () {
    $result = analyse([
        'title' => 'Arabic coffee: how to brew it well at home',
        'description' => 'A short guide to brewing Arabic coffee at home with cardamom, the right pot and good beans, plus how to serve it to your guests the traditional way.',
        'slug' => 'arabic-coffee-guide',
        'keyphrase' => 'Arabic Coffee',
        'html' => '<p>Brewing <strong>Arabic coffee</strong> is simple. '.filler(150).'.</p>'
            .'<h2>Serving Arabic coffee</h2><p>'.filler(150).'.</p>'
            .'<figure><img src="/a.jpg" alt="A pot of Arabic coffee"></figure>',
    ]);

    expect(seoChecks($result))->toBe([
        'keyphrase_title' => 'good',
        'keyphrase_description' => 'good',
        'keyphrase_slug' => 'good',
        'keyphrase_intro' => 'good',
        'keyphrase_density' => 'good',
        'keyphrase_subheading' => 'good',
        'image_alt' => 'good',
        'keyphrase_unique' => 'good',
        'title_length' => 'good',
        'description_length' => 'good',
    ])->and($result['seo']['score'])->toBe(100)
        ->and($result['seo']['rating'])->toBe('good');
});

it('flags a missing keyphrase everywhere in English', function () {
    $result = analyse([
        'title' => 'Ten quiet places to read in the city',
        'description' => 'Libraries, cafés and parks where you can sit with a book for hours, chosen by our readers this spring.',
        'slug' => 'quiet-places',
        'keyphrase' => 'arabic coffee',
        'html' => '<p>'.filler(80).'</p><p>coffee is mentioned once.</p>',
    ]);

    expect(seoChecks($result))->toMatchArray([
        'keyphrase_title' => 'bad',
        'keyphrase_description' => 'bad',
        'keyphrase_slug' => 'bad',
        'keyphrase_intro' => 'bad',
        'keyphrase_density' => 'bad',
        'keyphrase_subheading' => 'ok',
        'image_alt' => 'bad',
        'description_length' => 'ok',
    ])->and(seoMessage($result, 'keyphrase_density'))->toBe('The keyphrase does not appear in the text.')
        ->and($result['seo']['rating'])->toBe('bad');
});

it('rates the keyphrase words apart as orange in the slug, first paragraph and alt text', function () {
    $result = analyse([
        'title' => 'Coffee',
        'slug' => 'coffee-from-arabia-arabic-style',
        'keyphrase' => 'arabic coffee',
        'html' => '<p>The coffee we drink is Arabic in origin.</p><h2>Other notes</h2><p>'.filler(30).'</p><img src="/x.jpg" alt="A cup">',
    ]);

    expect(seoChecks($result))->toMatchArray([
        'keyphrase_slug' => 'ok',
        'keyphrase_intro' => 'ok',
        'keyphrase_subheading' => 'bad',
        'image_alt' => 'ok',
        'keyphrase_description' => 'bad',
        'description_length' => 'bad',
    ]);
});

it('asks for a keyphrase when none is set and still checks the lengths', function () {
    $result = analyse(['title' => 'A post', 'html' => '<p>Hello there.</p>']);

    expect(seoChecks($result))->toBe(['keyphrase' => 'bad', 'title_length' => 'ok', 'description_length' => 'bad'])
        ->and(seoMessage($result, 'keyphrase'))->toBe('No focus keyphrase yet. Add one to see the keyphrase checks.');
});

it('passes the keyphrase checks in Arabic after normalising hamza, taa marbuta, alef maqsura, tashkeel, tatweel and prefixes', function () {
    app()->setLocale('ar');
    $result = analyse([
        'locale' => 'ar',
        'title' => 'طريقة تحضير القَهوة العربيّة في البيت',
        'description' => 'دليل مختصر لتحضير القهوه العربيه في البيت بالهيل والدلة المناسبة والبن الجيد، وكيف تقدمها لضيوفك على الطريقة التقليدية التي يحبها الجميع.',
        'slug' => 'قهوة-عربية',
        'keyphrase' => 'القهوة العربية',
        'html' => '<p>تحضير قهوةٍ عربيـــة أصيلة أمر سهل. '.filler(150, 'نص').'.</p>'
            .'<h2>تقديم والقهوة العربية</h2><p>'.filler(150, 'نص').'.</p>'
            .'<img src="/a.jpg" alt="دلة بالقهوة العربية">',
    ]);

    expect(seoChecks($result))->toMatchArray([
        'keyphrase_title' => 'good',
        'keyphrase_description' => 'good',
        'keyphrase_slug' => 'good',
        'keyphrase_intro' => 'good',
        'keyphrase_density' => 'good',
        'keyphrase_subheading' => 'good',
        'image_alt' => 'good',
    ])->and(seoMessage($result, 'keyphrase_title'))->toBe('عنوان محركات البحث يتضمن العبارة المفتاحية.');
});

it('matches Arabic hamza and alef maqsura forms and reports misses in Arabic', function () {
    app()->setLocale('ar');
    $result = analyse([
        'locale' => 'ar',
        'title' => 'مستشفي الاطفال في الرياض',
        'description' => 'أخبار مُستشفى الأطفال',
        'slug' => 'children-hospital',
        'keyphrase' => 'مستشفى الأطفال',
        'html' => '<p>افتتح اليوم مبنى جديد.</p><img src="/x.jpg" alt="">',
    ]);

    expect(seoChecks($result))->toMatchArray([
        'keyphrase_title' => 'good',
        'keyphrase_description' => 'good',
        'keyphrase_slug' => 'bad',
        'keyphrase_intro' => 'bad',
        'image_alt' => 'ok',
    ])->and(seoMessage($result, 'keyphrase_slug'))->toBe('الرابط المختصر لا يتضمن العبارة المفتاحية.')
        ->and(Analyzer::key('مستشفى الأطفال'))->toBe(Analyzer::key('مُسْتَشْفي الاطفال'))
        ->and(Analyzer::key('القهوة العربية'))->toBe('قهوه عربيه');
});

it('keeps keyphrase density within 0.5% to 3%', function (int $words, int $times, string $rating, string $variant) {
    $html = '<p>'.trim(str_repeat('coffee ', $times).filler($words - $times)).'</p>';
    $result = analyse(['title' => 'T', 'keyphrase' => 'coffee', 'html' => $html]);
    $expected = __('qalam-seo::analysis.checks.keyphrase_density.'.$variant, [
        'density' => round($times / $words * 100, 1), 'count' => $times, 'min' => 0.5, 'max' => 3.0,
    ]);

    expect(seoChecks($result)['keyphrase_density'])->toBe($rating)
        ->and(seoMessage($result, 'keyphrase_density'))->toBe($expected);
})->with([
    'none' => [200, 0, 'bad', 'none'],
    'too low' => [300, 1, 'ok', 'low'],
    'lower bound' => [200, 1, 'good', 'good'],
    'upper bound' => [100, 3, 'good', 'good'],
    'too high' => [100, 4, 'bad', 'high'],
]);

it('counts a multi-word keyphrase by its words for density', function () {
    $result = analyse(['title' => 'T', 'keyphrase' => 'arabic coffee', 'html' => '<p>arabic coffee '.filler(98).'</p>']);

    expect(seoMessage($result, 'keyphrase_density'))->toContain('2%');
});

it('strips HTML, scripts, styles and entities before analysing', function () {
    $doc = Analyzer::parse('<p>Hello <strong>wor</strong>ld&nbsp;again &amp; more</p><script>var coffee = 1;</script><style>.coffee{color:red}</style><ul><li><p>One item</p></li></ul>');

    expect(array_column($doc['blocks'], 'text'))->toBe(['Hello world again & more', 'One item'])
        ->and($doc['words'])->toBe(6);

    $result = analyse(['title' => 'T', 'keyphrase' => 'coffee', 'html' => '<p>Tea only.</p><script>coffee()</script><!-- coffee -->']);

    expect(seoChecks($result)['keyphrase_density'])->toBe('bad');
});

it('treats plain text without block tags as one paragraph', function () {
    $doc = Analyzer::parse('Just some text<br>on two lines');

    expect($doc['blocks'])->toHaveCount(1)->and($doc['blocks'][0]['text'])->toBe('Just some text on two lines');
});

it('measures the title and description against approximate pixel limits', function () {
    $long = analyse(['title' => str_repeat('Wonderful ', 9), 'description' => str_repeat('Wonderful mountains ', 12)]);
    $short = analyse(['title' => 'Coffee', 'description' => 'Short text.']);
    $good = analyse(['title' => 'How to brew Arabic coffee at home', 'description' => str_repeat('Brew a good cup. ', 9)]);

    expect(seoChecks($long))->toMatchArray(['title_length' => 'ok', 'description_length' => 'ok'])
        ->and(seoMessage($long, 'title_length'))->toContain('Google cuts titles wider than about 600 pixels')
        ->and(seoChecks($short))->toMatchArray(['title_length' => 'ok', 'description_length' => 'ok'])
        ->and(seoMessage($short, 'description_length'))->toBe('The meta description is short: 11 characters. Aim for at least 120.')
        ->and(seoChecks($good))->toMatchArray(['title_length' => 'good', 'description_length' => 'good'])
        ->and(Analyzer::pixelWidth('iiii', 20))->toBeLessThan(Analyzer::pixelWidth('MMMM', 20))
        ->and(Analyzer::pixelWidth('قَهوة', 20))->toBe(Analyzer::pixelWidth('قهوة', 20));
});

it('checks English readability', function () {
    $long = 'This sentence keeps going and going with many more words than anyone would comfortably read aloud in a single breath today. ';
    $html = '<p>'.str_repeat($long, 4).'Short one.</p>'
        .'<p>The cake was eaten. The letter was written by her. The door was opened. The town is visited. Birds sing.</p>'
        .'<p>'.filler(210).'.</p>';
    $result = analyse(['title' => 'T', 'html' => $html]);

    expect(seoChecks($result, 'readability'))->toBe([
        'sentence_length' => 'bad',
        'paragraph_length' => 'bad',
        'subheading_distribution' => 'bad',
        'transition_words' => 'bad',
        'passive_voice' => 'bad',
        'consecutive_sentences' => 'bad',
    ])->and(seoMessage($result, 'sentence_length', 'readability'))->toBe('45% of sentences are longer than 20 words. Shorten some (aim for at most 25%).')
        ->and(seoMessage($result, 'passive_voice', 'readability'))->toStartWith('36% of sentences use the passive voice.')
        ->and(seoMessage($result, 'consecutive_sentences', 'readability'))->toStartWith('2 times')
        ->and(seoMessage($result, 'subheading_distribution', 'readability'))->toBe('The text is over 300 words and has no subheadings. Add some.');

    $once = analyse(['title' => 'T', 'html' => '<p>The sun rose. The birds sang. The town woke. Coffee was ready.</p>']);

    expect(seoChecks($once, 'readability')['consecutive_sentences'])->toBe('ok')
        ->and(seoMessage($once, 'consecutive_sentences', 'readability'))->toContain('("the")');
});

it('rates well written English as readable', function () {
    $html = '<p>Coffee is easy to make. However, good beans matter. For example, fresh beans taste sweeter. Also, grind them just before brewing.</p>'
        .'<h2>Water</h2><p>Use water just off the boil. Therefore, let the kettle rest. Pour slowly over the grounds.</p>';
    $result = analyse(['title' => 'T', 'html' => $html]);

    expect(seoChecks($result, 'readability'))->toBe([
        'sentence_length' => 'good',
        'paragraph_length' => 'good',
        'subheading_distribution' => 'good',
        'transition_words' => 'good',
        'passive_voice' => 'good',
        'consecutive_sentences' => 'good',
    ])->and($result['readability']['score'])->toBe(100);
});

it('flags long paragraphs as orange between 150 and 200 words and sections between 300 and 350 words', function () {
    $result = analyse(['title' => 'T', 'html' => '<h2>A</h2><p>'.filler(160).'.</p><p>'.filler(160).'.</p>']);

    expect(seoChecks($result, 'readability'))->toMatchArray(['paragraph_length' => 'ok', 'subheading_distribution' => 'ok']);
});

it('checks Arabic readability with Arabic transition words and without English-only checks', function () {
    app()->setLocale('ar');
    $html = '<p>القهوة مشروب قديم. ولكنّ طريقة تحضيرها تختلف. على سبيل المثال، يضيف بعضهم الهيل. لذلك تتنوع النكهات.</p>'
        .'<p>الماء الجيد مهم. بالإضافة إلى ذلك، يجب أن يكون البن طازجاً.</p>';
    $result = analyse(['title' => 'T', 'html' => $html, 'locale' => 'ar']);
    $checks = seoChecks($result, 'readability');

    expect($checks)->toBe([
        'sentence_length' => 'good',
        'paragraph_length' => 'good',
        'subheading_distribution' => 'good',
        'transition_words' => 'good',
        'consecutive_sentences' => 'good',
    ])->and($checks)->not->toHaveKey('passive_voice')
        ->and(seoMessage($result, 'transition_words', 'readability'))->toBe('67% من الجمل فيها أداة ربط.');
});

it('uses a 25 word sentence limit and repeated openings in Arabic', function () {
    $html = '<p>'.trim(str_repeat(filler(22, 'كلمة').'. ', 3)).' هذا أول. هذا ثان. هذا ثالث.</p>';
    $result = analyse(['title' => 'T', 'html' => $html, 'locale' => 'ar']);

    expect(seoChecks($result, 'readability'))->toMatchArray(['sentence_length' => 'good', 'transition_words' => 'bad', 'consecutive_sentences' => 'bad']);
});

it('reports when there is no text to read', function () {
    $result = analyse(['title' => 'T', 'html' => '<p> </p><img src="/a.jpg" alt="x">']);

    expect(seoChecks($result, 'readability'))->toBe(['text' => 'bad'])->and($result['readability']['rating'])->toBe('bad');
});

it('flags a focus keyphrase another post already uses, after normalisation', function () {
    $first = Post::factory()->create(['title' => 'قهوة']);
    $second = Post::factory()->create(['title' => 'شاي']);
    PostAnalysis::store($first, 'القهوة العربية');

    expect(PostAnalysis::taken('قهوة عربيّة', $second->id))->toBeTrue()
        ->and(PostAnalysis::taken('القهوة العربية', $first->id))->toBeFalse()
        ->and(PostAnalysis::taken('قهوة تركية', $second->id))->toBeFalse()
        ->and(seoChecks(PostAnalysis::forPost($second, 'قهوة عربية'))['keyphrase_unique'])->toBe('bad')
        ->and(seoChecks(PostAnalysis::forPost($first))['keyphrase_unique'])->toBe('good');

    $first->delete();

    expect(PostAnalysis::taken('قهوة عربية', $second->id))->toBeFalse();
});

it('saves the focus keyphrase and scores from the editor and loads it again', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    $post = Post::factory()->create(['title' => 'Arabic coffee at home', 'locale' => 'en']);

    Livewire::test(EditPost::class, ['record' => $post->getRouteKey()])
        ->assertFormSet([AnalysisPanel::KEYPHRASE => null])
        ->assertSee(__('qalam-seo::analysis.section'))
        ->fillForm([AnalysisPanel::KEYPHRASE => 'Arabic coffee', 'meta_description' => 'All about Arabic coffee.'])
        ->call('save')
        ->assertHasNoFormErrors();

    $row = PostSeo::query()->where('post_id', $post->id)->firstOrFail();

    expect($row->focus_keyphrase)->toBe('Arabic coffee')
        ->and($row->keyphrase_key)->toBe('arabic coffee')
        ->and($row->seo_score)->toBeGreaterThan(0)
        ->and($row->readability_score)->not->toBeNull();

    Livewire::test(EditPost::class, ['record' => $post->getRouteKey()])
        ->assertFormSet([AnalysisPanel::KEYPHRASE => 'Arabic coffee'])
        ->assertSee(__('qalam-seo::analysis.checks.keyphrase_title.good'));
});

it('saves a keyphrase when creating a post and recomputes scores when the post changes', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    app(\App\Core\Settings\Settings::class)->set('languages.enabled', ['ar', 'en']);

    Livewire::test(CreatePost::class)
        ->fillForm(['title' => 'قهوة عربية', 'slug' => 'arabic-coffee', 'status' => Post::DRAFT, 'locale' => 'ar', AnalysisPanel::KEYPHRASE => 'القهوة العربية'])
        ->call('create')
        ->assertHasNoFormErrors();

    $post = Post::query()->where('slug', 'arabic-coffee')->firstOrFail();
    $before = PostSeo::query()->where('post_id', $post->id)->value('seo_score');

    expect(PostSeo::query()->where('post_id', $post->id)->value('focus_keyphrase'))->toBe('القهوة العربية');

    $post->update(['meta_description' => 'كل ما تريد معرفته عن القهوة العربية وطريقة تحضيرها وتقديمها للضيوف في المناسبات والبيوت، مع نصائح لاختيار البن والهيل.']);

    expect(PostSeo::query()->where('post_id', $post->id)->value('seo_score'))->toBeGreaterThan($before);
});

it('analyses the unsaved editor state through the panel', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    $post = Post::factory()->create(['title' => 'Old title', 'locale' => 'en']);

    $component = Livewire::test(EditPost::class, ['record' => $post->getRouteKey()])
        ->fillForm(['title' => 'Arabic coffee guide', AnalysisPanel::KEYPHRASE => 'arabic coffee']);
    $key = $component->instance()->form->getComponent(fn ($c) => $c instanceof AnalysisPanel, withHidden: true)->getKey();

    $component->call('callSchemaComponentMethod', $key, 'analyze')
        ->assertReturned(fn (array $result) => collect($result['seo']['checks'])->firstWhere('id', 'keyphrase_title')['rating'] === 'good');

    expect(PostSeo::query()->where('post_id', $post->id)->value('focus_keyphrase'))->toBeNull();
});

it('shows SEO and readability dots in the posts list', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    $post = Post::factory()->create(['title' => 'Listed post']);
    PostAnalysis::store($post, 'listed post');

    $this->get('/admin/posts')->assertOk()
        ->assertSee(__('qalam-seo::analysis.column'))
        ->assertSee('data-rating="'.Analyzer::rating(PostSeo::query()->where('post_id', $post->id)->value('seo_score')).'"', false);
});

it('keeps the content analysis closed on a new post, open on a saved one, and only analyses while it is on screen', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    $post = Post::factory()->create(['title' => 'Arabic coffee at home', 'locale' => 'en']);

    $panel = fn (\Livewire\Features\SupportTesting\Testable $page) => collect($page->instance()->getSchema('form')->getFlatComponents(withActions: false, withHidden: true))
        ->first(fn ($component) => $component instanceof \Filament\Schemas\Components\Section && $component->getHeading() === __('qalam-seo::analysis.section'));

    $new = $panel(Livewire::test(\App\Filament\Resources\Posts\Pages\CreatePost::class));
    $saved = $panel(Livewire::test(EditPost::class, ['record' => $post->getRouteKey()]));

    expect($new)->not->toBeNull()
        ->and($new->isCollapsible())->toBeTrue()
        ->and($new->isCollapsed())->toBeTrue()
        ->and($saved->isCollapsible())->toBeTrue()
        ->and($saved->isCollapsed())->toBeFalse();

    $view = file_get_contents(dirname(__DIR__).'/resources/views/analysis-panel.blade.php');

    expect($view)->toContain('IntersectionObserver')
        ->toContain('if (this.shown) this.queue(1200)')
        ->toContain('if (this.shown && this.stale) this.queue(0)')
        ->toContain('this.stale = true')
        ->not->toContain('x-on:input="queue()"');
});
