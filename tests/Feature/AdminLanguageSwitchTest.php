<?php

use App\Models\User;

it('offers English in the user menu of the Arabic admin', function () {
    $html = $this->actingAs(User::factory()->role('admin')->create(['locale' => 'ar']))->get('/admin')->assertOk()->getContent();

    expect($html)->toContain('lang="ar"')->toContain("mountAction('locale-en')")->not->toContain("mountAction('locale-ar')");
});

it('offers Arabic in the user menu of the English admin', function () {
    $html = $this->actingAs(User::factory()->role('admin')->create(['locale' => 'en']))->get('/admin')->assertOk()->getContent();

    expect($html)->toContain('lang="en"')->toContain("mountAction('locale-ar')")->not->toContain("mountAction('locale-en')");
});

it('uses the Arabic comma in admin table dates only in Arabic', function () {
    $this->actingAs(\App\Models\User::factory()->role('admin')->create());
    $table = fn () => \Filament\Tables\Table::make(\Livewire\Livewire::test(\App\Filament\Resources\Users\Pages\ListUsers::class)->instance());

    app()->setLocale('ar');
    expect($table()->getDefaultDateTimeDisplayFormat())->toBe('j M Y، H:i');

    app()->setLocale('en');
    expect($table()->getDefaultDateTimeDisplayFormat())->toBe('j M Y, H:i');
});
