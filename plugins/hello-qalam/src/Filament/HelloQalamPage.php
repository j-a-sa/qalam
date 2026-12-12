<?php

namespace HelloQalam\Filament;

use BackedEnum;
use Filament\Pages\Page;
use HelloQalam\Greeting;
use UnitEnum;

class HelloQalamPage extends Page
{
    protected static ?string $slug = 'hello-qalam';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-hand-raised';

    protected static ?int $navigationSort = 99;

    protected string $view = 'hello-qalam::admin';

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.system');
    }

    public static function getNavigationLabel(): string
    {
        return __('hello-qalam::messages.name');
    }

    public function getTitle(): string
    {
        return __('hello-qalam::messages.name');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('plugins.manage') ?? false;
    }

    public function getViewData(): array
    {
        return [
            'greetings' => Greeting::query()->latest('id')->limit(20)->get(),
            'total' => Greeting::query()->count(),
        ];
    }
}
