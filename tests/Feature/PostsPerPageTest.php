<?php

use App\Core\Cache\PageCache;
use App\Core\Settings\Settings;
use App\Filament\Pages\SiteSettings;
use App\Http\Controllers\FrontendController;
use App\Models\Post;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    app(PageCache::class)->flush();
});

afterEach(fn () => app(PageCache::class)->flush());

it('shows ten posts per listing page until the reading setting says otherwise', function () {
    Post::factory()->published()->count(7)->create();

    expect(FrontendController::perPage())->toBe(FrontendController::PER_PAGE);
    $this->get('/?page=2')->assertNotFound();

    app(Settings::class)->set('reading.posts_per_page', 3);

    expect(FrontendController::perPage())->toBe(3);
    $this->get('/?page=3')->assertOk();
    $this->get('/?page=4')->assertNotFound();
});

it('keeps the posts per page between one and fifty', function (mixed $stored, int $expected) {
    app(Settings::class)->set('reading.posts_per_page', $stored);

    expect(FrontendController::perPage())->toBe($expected);
})->with([
    'zero' => [0, 1],
    'negative' => [-4, 1],
    'too many' => [500, FrontendController::MAX_PER_PAGE],
    'text' => ['many', FrontendController::PER_PAGE],
    'numeric text' => ['12', 12],
    'nothing' => [null, FrontendController::PER_PAGE],
]);

it('saves the posts per page from the settings page and refuses values out of range', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(SiteSettings::class)->set('data.reading.posts_per_page', 0)->call('save')
        ->assertHasErrors(['data.reading.posts_per_page']);

    Livewire::test(SiteSettings::class)->set('data.reading.posts_per_page', 51)->call('save')
        ->assertHasErrors(['data.reading.posts_per_page']);

    Livewire::test(SiteSettings::class)->set('data.reading.posts_per_page', 6)->call('save')->assertHasNoErrors();

    expect((int) app(Settings::class)->get('reading.posts_per_page'))->toBe(6);
});
