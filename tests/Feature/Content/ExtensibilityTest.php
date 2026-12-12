<?php

use App\Content\ContentTypes;
use App\Content\Models\ContentType;
use App\Content\Models\FieldGroup;
use App\Content\Permalinks;
use App\Content\Values;
use App\Filament\Pages\Content\PermalinkSettings;
use App\Models\Post;
use App\Models\User;
use App\Plugins\Hooks;
use App\Themes\ViewData;
use Illuminate\Database\Eloquent\Builder;

beforeEach(function () {
    ContentTypes::forget();
    Values::forget();
    Permalinks::forget();
});

afterEach(function () {
    ContentTypes::unregister('books');
    ContentTypes::forget();
    Permalinks::forget();
});

it('registers a content type from code with labels, supports and an archive', function () {
    ContentTypes::register('books', [
        'name' => ['ar' => 'كتاب', 'en' => 'Book'],
        'plural' => ['ar' => 'الكتب', 'en' => 'Books'],
        'icon' => 'heroicon-o-book-open',
        'supports' => ['editor', 'thumbnail', 'nonsense'],
    ]);

    $type = ContentTypes::type('books');

    app()->setLocale('en');
    expect($type)->toBeInstanceOf(ContentType::class)
        ->and($type->isRegistered())->toBeTrue()
        ->and($type->plural)->toBe('Books')
        ->and($type->allows('thumbnail'))->toBeTrue()
        ->and($type->allows('excerpt'))->toBeFalse()
        ->and(ContentTypes::allows('books', 'nonsense'))->toBeFalse();

    Post::factory()->published()->create(['type' => 'books', 'title' => 'Al-Muqaddimah', 'slug' => 'muqaddimah']);

    $this->get('/books')->assertOk()->assertSee('Al-Muqaddimah');
    $this->get('/books/muqaddimah')->assertOk()->assertSee('Al-Muqaddimah');
});

it('refuses invalid or reserved content type slugs', function (string $slug) {
    ContentTypes::register($slug, ['name' => 'x']);
})->with(['Bad', 'a', 'post', 'author'])->throws(InvalidArgumentException::class);

it('lets a type the owner created win over a registered one with the same slug', function () {
    ContentType::query()->create(['name' => 'مشروع', 'plural' => 'مشاريع', 'slug' => 'books', 'per_page' => 12]);
    ContentTypes::register('books', ['name' => 'Book']);

    expect(ContentTypes::type('books')->isRegistered())->toBeFalse();
});

it('lists types and serves entries of a custom type through the API', function () {
    ContentTypes::register('books', ['name' => ['en' => 'Book'], 'plural' => ['en' => 'Books']]);
    FieldGroup::query()->create(['title' => 'Book', 'locations' => ['books'], 'position' => 'main', 'fields' => [['label' => 'Author', 'name' => 'writer', 'type' => 'text']]]);
    $book = Post::factory()->published()->create(['type' => 'books', 'slug' => 'muqaddimah']);
    Values::store($book, ['writer' => 'Ibn Khaldun']);
    Post::factory()->published()->create(['title' => 'A normal post']);

    $types = $this->getJson('/api/v1/types')->assertOk()->json('data');
    $books = collect($types)->firstWhere('slug', 'books');

    expect(collect($types)->pluck('slug')->all())->toContain('post', 'page', 'books')
        ->and($books['endpoint'])->toEndWith('/api/v1/content/books')
        ->and($books['fields'][0]['name'])->toBe('writer');

    $this->getJson('/api/v1/content/books')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $book->id);
    $this->getJson('/api/v1/content/books/'.$book->id)->assertOk()->assertJsonPath('data.fields.writer', 'Ibn Khaldun');
    $this->getJson('/api/v1/content/movies')->assertNotFound();
});

it('fires content actions across a post lifecycle', function () {
    $fired = [];

    foreach (['creating', 'created', 'publishing', 'updating', 'trashed', 'restored', 'force_deleted'] as $event) {
        Hooks::action('content.post.'.$event, function (Post $post, string $type) use (&$fired, $event) {
            $fired[] = $event.':'.$type;
        });
    }

    $post = Post::factory()->create(['status' => Post::DRAFT]);
    $post->update(['status' => Post::PUBLISHED, 'published_at' => now()]);
    $post->delete();
    $post->restore();
    $post->forceDelete();

    expect($fired)->toContain('creating:post', 'created:post', 'publishing:post', 'updating:post', 'trashed:post', 'restored:post', 'force_deleted:post');
});

it('lets filters change display data and archive queries', function () {
    Post::factory()->published()->create(['title' => 'Visible']);
    Post::factory()->published()->create(['title' => 'Hidden']);

    Hooks::filter('display.post.title', fn (string $title) => '« '.$title.' »');
    Hooks::filter('query.home.posts', fn (Builder $query) => $query->where('title', '!=', 'Hidden'));

    $this->get('/')->assertOk()->assertSee('« Visible »')->assertDontSee('Hidden');
});

it('adds field text to search and formats Hijri dates', function () {
    ContentTypes::register('books', ['name' => 'Book']);
    FieldGroup::query()->create(['title' => 'Book', 'locations' => ['books'], 'position' => 'main', 'fields' => [
        ['label' => 'Author', 'name' => 'writer', 'type' => 'text'],
        ['label' => 'Written', 'name' => 'written', 'type' => 'date', 'calendar' => 'hijri'],
    ]]);
    $book = Post::factory()->published()->create(['type' => 'books']);
    Values::store($book, ['writer' => 'Ibn Khaldun', 'written' => '2024-07-08']);

    expect(mb_strtolower((string) $book->fresh()->search_text))->toContain('khaldun');

    $values = Values::forTheme($book->fresh());

    expect($values['written'])->toBe('2024-07-08')
        ->and($values['written_label'])->toContain('1446');
});

it('changes permalink bases and redirects the old type address', function () {
    ContentTypes::register('books', ['name' => 'Book']);
    $book = Post::factory()->published()->create(['type' => 'books', 'slug' => 'muqaddimah']);

    expect(Permalinks::save(['types' => ['books' => 'library']]))->toBeNull();

    $this->get('/books/muqaddimah')->assertStatus(301)->assertRedirect(ViewData::link('/library/muqaddimah'));
    $this->get('/books')->assertStatus(301)->assertRedirect(ViewData::link('/library'));
    $this->get('/library/muqaddimah')->assertOk();
    expect(ViewData::postUrl($book))->toEndWith('/library/muqaddimah');
});

it('validates permalink bases and keeps a redirect chain pointing at the live base', function () {
    expect(Permalinks::save(['post' => 'admin']))->not->toBeNull()
        ->and(Permalinks::save(['post' => 'Bad Base']))->not->toBeNull()
        ->and(Permalinks::save(['post' => 'tag']))->not->toBeNull()
        ->and(Permalinks::save(['post' => 'articles']))->toBeNull()
        ->and(Permalinks::save(['post' => 'writing']))->toBeNull()
        ->and(Permalinks::redirect('blog/hello'))->toBe('/writing/hello')
        ->and(Permalinks::redirect('articles/hello'))->toBe('/writing/hello')
        ->and(Permalinks::redirect('writing/hello'))->toBeNull()
        ->and(Permalinks::base('post'))->toBe('writing');
});

it('shows the permalinks page to settings managers only', function () {
    $admin = User::factory()->role('admin')->create();

    $this->actingAs($admin)->get('/admin/permalinks')->assertOk()->assertSee(__('fields.permalinks.title'));
    expect(PermalinkSettings::canAccess())->toBeTrue();

    $this->actingAs(User::factory()->role('editor')->create());
    expect(PermalinkSettings::canAccess())->toBeFalse();
});
