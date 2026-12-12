<?php

use App\Core\Settings\Settings;
use App\Filament\Pages\ReadyMadeSites;
use App\Kits\DemoKitSwitch;
use App\Kits\SiteKits;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Livewire\Livewire;

it('describes every site kit with a theme, plugins and bilingual pages', function () {
    $kits = app(SiteKits::class)->all();

    expect(array_keys($kits))->toContain('store', 'clinic', 'restaurant', 'charity', 'education', 'company', 'news');

    foreach ($kits as $slug => $kit) {
        expect($kit['name'])->toHaveKeys(['ar', 'en'])
            ->and($kit['description'])->toHaveKeys(['ar', 'en'])
            ->and($kit['theme'])->toStartWith('qalam-')
            ->and($kit['plugins'])->not->toBeEmpty()
            ->and(array_diff(array_keys($kit['content']), $kit['plugins']))->toBe([], $slug.' has content for a plugin it does not install')
            ->and(collect($kit['pages'])->where('front', true)->count())->toBeLessThanOrEqual(1);

        foreach (collect($kit['content'])->flatten(1)->pluck('image')->filter() as $image) {
            expect(resource_path('demo-images/'.$image))->toBeFile();
        }

        foreach ($kit['pages'] as $page) {
            expect($page['title'])->toHaveKeys(['ar', 'en'])
                ->and($page['blocks'])->toHaveKeys(['ar', 'en'])
                ->and(count($page['blocks']['ar']))->toBe(count($page['blocks']['en']), $slug.'/'.$page['slug'].' has different Arabic and English sections');
        }
    }
});

it('lists the ready-made sites for administrators of the public demo only', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    expect(ReadyMadeSites::canAccess())->toBeFalse();

    config(['qalam.demo.enabled' => true]);
    $this->actingAs(User::factory()->role('editor')->create());
    expect(ReadyMadeSites::canAccess())->toBeFalse();

    $this->actingAs(User::factory()->role('admin')->create());
    Livewire::test(ReadyMadeSites::class)->assertOk()->assertSee('متجر إلكتروني')->assertSee('عيادة أو مركز طبي')->assertSee('طبّق على موقعي');
});

it('on the public demo only queues a switch, at most once every few minutes', function () {
    config(['qalam.demo.enabled' => true]);
    $switch = app(DemoKitSwitch::class);
    File::delete($switch->path());
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(ReadyMadeSites::class)->call('apply', 'clinic')->assertNotified(__('kits.demo_requested'));

    expect($switch->state()['request'])->toBe('clinic')
        ->and(app(Settings::class)->get('kits.current'))->toBeNull();

    Livewire::test(ReadyMadeSites::class)->call('apply', 'store')->assertNotified(__('kits.demo_wait', ['minutes' => 5]));
    expect($switch->state()['request'])->toBe('clinic');

    expect($switch->take())->toBe('clinic');
    $switch->switched('clinic');
    expect($switch->wait())->toBeGreaterThan(DemoKitSwitch::COOLDOWN_SECONDS - 5)
        ->and($switch->request('store'))->toBeFalse();

    $switch->switched(null);
    expect($switch->request('store'))->toBeTrue();
    File::delete($switch->path());
});

it('does nothing on the scheduled switch when no visitor asked for a kit', function () {
    config(['qalam.demo.enabled' => true]);
    File::delete(app(DemoKitSwitch::class)->path());

    $this->artisan('qalam:demo', ['--switch-kit' => true, '--force' => true])->assertSuccessful();
    expect(app(Settings::class)->get('kits.current'))->toBeNull();
});

it('applies a requested kit in a new process on the scheduled switch', function () {
    config(['qalam.demo.enabled' => true]);
    Process::fake();
    $switch = app(DemoKitSwitch::class);
    File::delete($switch->path());
    $switch->request('clinic');

    $this->artisan('qalam:demo', ['--switch-kit' => true, '--force' => true])->assertSuccessful();

    Process::assertRan(fn ($process) => in_array('--kit=clinic', (array) $process->command, true));
    expect($switch->state())->toMatchArray(['request' => null, 'current' => 'clinic'])
        ->and($switch->wait())->toBeGreaterThan(0);

    File::delete($switch->path());
});

it('refuses an unknown kit', function () {
    expect(fn () => app(SiteKits::class)->apply('nope'))->toThrow(RuntimeException::class, 'Unknown site kit: nope');
});

it('keeps a real site’s own name and tagline, and replaces only empty or sample ones outside the demo', function () {
    $file = resource_path('kits/zz-identity-test.json');
    File::put($file, json_encode(['theme' => 'qalam-default', 'plugins' => [], 'settings' => ['general.site_title' => 'Kit name', 'general.tagline' => 'Kit tagline']]));
    $clinic = app(SiteKits::class)->find('clinic')['settings'];
    $settings = app(Settings::class);

    try {
        config(['qalam.demo.enabled' => false]);
        $settings->setMany(['general.site_title' => 'My company', 'general.tagline' => $clinic['general.tagline']]);
        app(SiteKits::class)->apply('zz-identity-test');

        expect($settings->get('general.site_title'))->toBe('My company')
            ->and($settings->get('general.tagline'))->toBe('Kit tagline')
            ->and($settings->get('kits.current'))->toBe('zz-identity-test');

        $settings->setMany(['general.site_title' => '']);
        app(SiteKits::class)->apply('zz-identity-test');
        expect($settings->get('general.site_title'))->toBe('Kit name');

        config(['qalam.demo.enabled' => true]);
        $settings->setMany(['general.site_title' => 'Visitor edit', 'general.tagline' => 'Visitor tagline']);
        app(SiteKits::class)->apply('zz-identity-test');
        expect($settings->get('general.site_title'))->toBe('Kit name')
            ->and($settings->get('general.tagline'))->toBe('Kit tagline');
    } finally {
        File::delete($file);
    }
});
