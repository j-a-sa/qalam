<?php

declare(strict_types=1);

namespace App\Filament\Pages\Content;

use App\Content\ContentTypes;
use App\Content\FormBuilder;
use App\Content\Models\FieldGroup;
use App\Content\Options;
use App\Content\Values;
use App\Filament\Concerns\InAdminHub;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use UnitEnum;

class SiteOptions extends Page
{
    use InAdminHub;

    protected static ?string $slug = 'site-options';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-globe-alt';

    protected static ?int $navigationSort = 76;

    protected string $view = 'content.options';

    public ?array $data = [];

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.system');
    }

    public static function getNavigationLabel(): string
    {
        return __('fields.site_options');
    }

    public function getTitle(): string
    {
        return __('fields.site_options');
    }

    public static function canAccess(): bool
    {
        return (auth()->user()?->can('settings.manage') ?? false) && ContentTypes::groupsFor(ContentTypes::OPTIONS)->isNotEmpty();
    }

    public function mount(): void
    {
        $this->form->fill(Values::toEditor(ContentTypes::fieldsFor(ContentTypes::OPTIONS), Options::raw()));
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components(
            ContentTypes::groupsFor(ContentTypes::OPTIONS)->map(fn (FieldGroup $group) => FormBuilder::section($group, ContentTypes::OPTIONS))->values()->all()
        );
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        Options::store((array) $this->form->getState());
        Notification::make()->success()->title(__('fields.options_saved'))->send();
    }
}
