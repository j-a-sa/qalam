<?php

use App\Models\Post;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use QalamSecurity\Config;
use QalamSecurity\Filament\SecurityPage;
use QalamSecurity\Http\LoginGate;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-security'))->toBe([]);
});

it('hides the dashboard sign-in behind the custom address until it is opened', function () {
    Config::save(['login_slug' => 'my-door']);

    $this->get('/admin/login')->assertNotFound();
    $this->get('/admin/password-reset/request')->assertNotFound();
    $this->get('/admin')->assertRedirect();

    $open = $this->get('/my-door')->assertRedirect(url('/admin/login'));
    $token = $open->getCookie(LoginGate::COOKIE, false)?->getValue();
    expect($token)->not->toBeNull();

    $this->withUnencryptedCookie(LoginGate::COOKIE, $token)->get('/admin/login')->assertOk();
    $this->withUnencryptedCookie(LoginGate::COOKIE, 'forged')->get('/admin/login')->assertNotFound();
    expect($this->get('/admin/password-reset/reset?email=a%40b.c&token=x')->status())->not->toBe(404);

    Config::save(['login_slug' => 'new-door']);
    $this->withUnencryptedCookie(LoginGate::COOKIE, $token)->get('/admin/login')->assertNotFound();

    config(['qalam.demo.enabled' => true]);
    $this->get('/admin/login')->assertOk();
});

it('checks the sign-in address and emails every administrator when it changes', function () {
    config(['mail.default' => 'array']);
    Post::factory()->page()->published()->create(['slug' => 'about-us']);
    $this->actingAs(User::factory()->role('admin')->create(['email' => 'boss@example.com']));
    User::factory()->role('admin')->create(['email' => 'second@example.com']);

    foreach (['admin', 'login', 'about-us', 'ab', 'Bad Slug!'] as $bad) {
        Livewire::test(SecurityPage::class)->set('data.login_slug', $bad)->call('save')->assertHasFormErrors(['login_slug']);
    }

    expect(Config::get()['login_slug'])->toBe('');

    Livewire::test(SecurityPage::class)->set('data.login_slug', ' Team-Door/ ')->call('save')->assertHasNoFormErrors();
    expect(Config::get()['login_slug'])->toBe('team-door');

    $messages = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages();
    expect($messages)->toHaveCount(1);
    $email = $messages[0]->getOriginalMessage();
    expect(collect($email->getTo())->map->getAddress()->sort()->values()->all())->toBe(['boss@example.com', 'second@example.com'])
        ->and($email->getTextBody())->toContain(url('/team-door'));

    Livewire::test(SecurityPage::class)->set('data.traffic_days', 3)->call('save')->assertHasNoFormErrors();
    expect(app('mail.manager')->mailer('array')->getSymfonyTransport()->messages())->toHaveCount(1);
});
