<?php

declare(strict_types=1);

namespace App\Filament\Pages\Content;

use App\Content\ContentTypes;
use App\Content\Permalinks;
use App\Filament\Concerns\InAdminHub;
use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use UnitEnum;

class PermalinkSettings extends Page
{
    use InAdminHub;

    protected static ?string $slug = 'permalinks';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-link';

    protected static ?int $navigationSort = 78;

    protected string $view = 'admin.content.permalinks';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->can('settings.manage') && ! $user->isDemoAdmin();
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.system');
    }

    public static function getNavigationLabel(): string
    {
        return __('fields.permalinks.title');
    }

    public function getTitle(): string
    {
        return __('fields.permalinks.title');
    }

    public function getSubheading(): ?string
    {
        return __('fields.permalinks.lead');
    }

    public function mount(): void
    {
        $bases = Permalinks::bases();

        $this->form->fill([
            'post' => $bases['post'],
            'category' => $bases['category'],
            'tag' => $bases['tag'],
            'author' => $bases['author'],
            'types' => ContentTypes::types()->keys()->mapWithKeys(fn (string $slug) => [$slug => Permalinks::type($slug)])->all(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $input = fn (string $name, string $label) => TextInput::make($name)
            ->label($label)
            ->required()
            ->maxLength(40)
            ->regex(Permalinks::PATTERN)
            ->prefix(url('/').'/')
            ->suffix('/…')
            ->extraInputAttributes(['dir' => 'ltr']);

        return $schema
            ->statePath('data')
            ->components([
                Section::make(__('fields.permalinks.core'))->columns(2)->schema([
                    $input('post', __('content.posts.plural')),
                    $input('category', __('content.categories.plural')),
                    $input('tag', __('content.tags.plural')),
                    $input('author', __('fields.permalinks.authors')),
                ]),
                Section::make(__('fields.permalinks.types'))
                    ->description(__('fields.permalinks.types_help'))
                    ->columns(2)
                    ->visible(fn () => ContentTypes::types()->isNotEmpty())
                    ->schema(ContentTypes::types()->map(fn ($type, string $slug) => $input('types.'.$slug, (string) $type->plural))->values()->all()),
            ]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $state = $this->form->getState();
        $error = Permalinks::save([
            'post' => (string) ($state['post'] ?? ''),
            'category' => (string) ($state['category'] ?? ''),
            'tag' => (string) ($state['tag'] ?? ''),
            'author' => (string) ($state['author'] ?? ''),
            'types' => (array) ($state['types'] ?? []),
        ]);

        if ($error !== null) {
            Notification::make()->title($error)->danger()->send();

            return;
        }

        Notification::make()->title(__('fields.permalinks.saved'))->body(__('fields.permalinks.saved_help'))->success()->send();
    }
}
