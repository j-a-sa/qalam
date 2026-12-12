<?php

use App\Core\Settings\Settings;
use App\Filament\Pages\Dashboard;
use App\Filament\Widgets\FirstSteps;
use App\Models\Post;
use App\Models\User;
use Livewire\Livewire;

it('shows new sites what to do first and ticks off what is done', function () {
    app()->setLocale('en');
    $this->actingAs(User::factory()->role('admin')->create());

    $this->get(Dashboard::getUrl())->assertOk()->assertSee(__('dashboard.first_steps.heading'));

    $steps = collect(FirstSteps::steps())->keyBy('key');
    expect($steps['seo']['done'])->toBeFalse()->and($steps['page']['done'])->toBeFalse();

    app(Settings::class)->setMany(['seo.meta_description' => 'A site.', 'general.tagline' => 'Tag']);
    Post::factory()->create(['type' => Post::TYPE_PAGE, 'status' => Post::PUBLISHED, 'published_at' => now()->subMinute()]);

    $steps = collect(FirstSteps::steps())->keyBy('key');
    expect($steps['seo']['done'])->toBeTrue()
        ->and($steps['identity']['done'])->toBeTrue()
        ->and($steps['page']['done'])->toBeTrue();
});

it('lets an admin hide the first steps for good', function () {
    app()->setLocale('en');
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(FirstSteps::class)->call('dismiss');

    expect(FirstSteps::canView())->toBeFalse();
    $this->get(Dashboard::getUrl())->assertOk()->assertDontSee(__('dashboard.first_steps.heading'));
});

it('does not show the first steps to editors or on the demo', function () {
    $this->actingAs(User::factory()->role('editor')->create());

    expect(FirstSteps::canView())->toBeFalse();

    $this->actingAs(User::factory()->role('admin')->create());
    config(['qalam.demo.enabled' => true]);

    expect(FirstSteps::canView())->toBeFalse();
});
