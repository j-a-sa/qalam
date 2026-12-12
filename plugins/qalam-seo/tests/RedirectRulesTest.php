<?php

use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use QalamSeo\Filament\Resources\Redirects\Pages\CreateRedirect;
use QalamSeo\Models\Redirect;
use QalamSeo\RedirectCsv;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-seo'))->toBe([]);
});

it('redirects with regular expressions and captured groups, after exact and wildcard rules', function () {
    Redirect::query()->create(['from_path' => '^/products/([0-9]+)/?(.*)$', 'to_url' => '/shop/item-$1', 'status' => 301, 'is_regex' => true]);
    Redirect::query()->create(['from_path' => '/products/1', 'to_url' => '/exact-wins', 'status' => 301]);
    Redirect::query()->create(['from_path' => '^/news/(\d{4})/', 'to_url' => 'https://archive.example.com/$1', 'status' => 302, 'is_regex' => true]);

    $this->get('/products/42/blue-shirt')->assertRedirect('/shop/item-42')->assertStatus(301);
    $this->get('/Products/7')->assertRedirect('/shop/item-7');
    $this->get('/products/1')->assertRedirect('/exact-wins');
    $this->get('/news/2019/old-story')->assertRedirect('https://archive.example.com/2019')->assertStatus(302);
    $this->get('/products/abc')->assertNotFound();
});

it('never lets a regex rule redirect to another host from a relative target or to the same path', function () {
    Redirect::query()->create(['from_path' => '^/go/(.*)$', 'to_url' => '/$1', 'status' => 301, 'is_regex' => true]);
    Redirect::query()->create(['from_path' => '^/same/(.*)$', 'to_url' => '/same/$1', 'status' => 301, 'is_regex' => true]);

    expect(Redirect::match('/go//evil.example.com'))->toBeNull()
        ->and(Redirect::match('/same/page'))->toBeNull()
        ->and(Redirect::match('/go/about')['to'])->toBe('/about');
});

it('refuses invalid regular expressions', function () {
    expect(fn () => Redirect::query()->create(['from_path' => '^/broken/(', 'to_url' => '/x', 'status' => 301, 'is_regex' => true]))
        ->toThrow(ValidationException::class);

    $this->actingAs(User::factory()->role('admin')->create());
    Livewire::test(CreateRedirect::class)
        ->fillForm(['is_regex' => true, 'from_path' => '^/a/[', 'status' => 301, 'to_url' => '/b'])
        ->call('create')
        ->assertHasFormErrors(['from_path']);

    Livewire::test(CreateRedirect::class)
        ->fillForm(['is_regex' => true, 'from_path' => '^/Old-Section/(.*)$', 'status' => 301, 'to_url' => '/new/$1'])
        ->call('create')
        ->assertHasNoFormErrors();
    expect(Redirect::query()->where('is_regex', true)->value('from_path'))->toBe('^/Old-Section/(.*)$');
});

it('imports redirects from CSV and exports them again', function () {
    Redirect::query()->create(['from_path' => '/kept', 'to_url' => '/original', 'status' => 301]);

    $result = RedirectCsv::import("\xEF\xBB\xBF"."source,target,code\n/old-page,/new-page,301\nhttps://old.example.com/Blog/Post/,/articles/post\n/gone,,410\n/kept,/changed,302\n/,/home\n/loop,/loop\n/no-target,\n");

    expect($result)->toBe(['imported' => 3, 'skipped' => 4])
        ->and(Redirect::query()->where('from_path', '/old-page')->value('to_url'))->toBe('/new-page')
        ->and(Redirect::query()->where('from_path', '/blog/post')->value('status'))->toBe(301)
        ->and(Redirect::query()->where('from_path', '/gone')->value('status'))->toBe(410)
        ->and(Redirect::query()->where('from_path', '/kept')->value('to_url'))->toBe('/original');

    expect(RedirectCsv::import("/kept,/changed,302\n", true))->toBe(['imported' => 1, 'skipped' => 0])
        ->and(Redirect::query()->where('from_path', '/kept')->first())->to_url->toBe('/changed')->status->toBe(302);

    $csv = RedirectCsv::export();
    expect($csv)->toStartWith("\xEF\xBB\xBF"."from,to,status,regex\n")->toContain("/old-page,/new-page,301,0\n")->toContain('/gone,,410,0');
});
