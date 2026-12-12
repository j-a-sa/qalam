<?php

declare(strict_types=1);

namespace App\Filament\Pages\Api;

use App\Api\Abilities;
use App\Core\Security\PasswordConfirmation;
use App\Filament\Concerns\InAdminHub;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\PersonalAccessToken;
use UnitEnum;

class ApiTokens extends Page implements HasTable
{
    use InAdminHub, InteractsWithTable;

    protected static ?string $slug = 'api/tokens';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-key';

    protected static ?int $navigationSort = 77;

    public ?string $plainTextToken = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->can('access admin') && ! $user->isDemoAdmin();
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.system');
    }

    public static function getNavigationLabel(): string
    {
        return __('api.admin.tokens.title');
    }

    public function getTitle(): string
    {
        return __('api.admin.tokens.title');
    }

    public function getSubheading(): ?string
    {
        return __('api.admin.tokens.lead');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('create')
                ->label(__('api.admin.tokens.create'))
                ->icon('heroicon-o-plus')
                ->schema([
                    TextInput::make('name')->label(__('api.admin.tokens.name'))->required()->maxLength(120),
                    CheckboxList::make('abilities')
                        ->label(__('api.admin.tokens.abilities'))
                        ->options(Abilities::all())
                        ->default([Abilities::CONTENT_READ])
                        ->columns(2)
                        ->required(),
                    DatePicker::make('expires_at')
                        ->label(__('api.admin.tokens.expires_at'))
                        ->helperText(__('api.admin.tokens.expires_help'))
                        ->minDate(now()->addDay()->startOfDay()),
                    PasswordConfirmation::field(),
                ])
                ->action(fn (array $data) => $this->createToken($data)),
        ];
    }

    public function createToken(array $data): void
    {
        abort_unless(static::canAccess() && PasswordConfirmation::confirmed(), 403);

        $abilities = array_values(array_intersect((array) ($data['abilities'] ?? []), array_keys(Abilities::all())));
        $expires = filled($data['expires_at'] ?? null) ? Carbon::parse($data['expires_at'])->endOfDay() : null;
        $token = auth()->user()->createToken(mb_substr(trim((string) $data['name']), 0, 120), $abilities ?: [Abilities::CONTENT_READ], $expires);
        $this->plainTextToken = $token->plainTextToken;

        Notification::make()->title(__('api.admin.tokens.created'))->body(__('api.admin.tokens.copy_now'))->success()->send();
    }

    public function dismissToken(): void
    {
        $this->plainTextToken = null;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('api.admin.tokens.new_token'))
                ->description(__('api.admin.tokens.copy_now'))
                ->visible(fn () => $this->plainTextToken !== null)
                ->schema([
                    TextEntry::make('plain')
                        ->hiddenLabel()
                        ->state(fn () => $this->plainTextToken)
                        ->copyable()
                        ->fontFamily('mono')
                        ->extraAttributes(['dir' => 'ltr']),
                ])
                ->footerActions([
                    Action::make('dismiss')->label(__('api.admin.tokens.dismiss'))->color('gray')->action(fn () => $this->dismissToken()),
                ]),
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        $manager = auth()->user()?->can('users.manage') ?? false;

        return $table
            ->query(fn (): Builder => PersonalAccessToken::query()
                ->with('tokenable')
                ->where('tokenable_type', (new User)->getMorphClass())
                ->when(! $manager, fn (Builder $q) => $q->where('tokenable_id', auth()->id())))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->label(__('api.admin.tokens.name'))->weight('bold')->searchable(),
                TextColumn::make('tokenable.name')->label(__('api.admin.tokens.owner'))->visible($manager),
                TextColumn::make('abilities')->label(__('api.admin.tokens.abilities'))->badge()->color('gray'),
                TextColumn::make('last_used_at')->label(__('api.admin.tokens.last_used'))->placeholder(__('api.admin.tokens.never'))
                    ->formatStateUsing(fn ($state) => $state ? qalam_admin_date($state) : null)->sortable(),
                TextColumn::make('expires_at')->label(__('api.admin.tokens.expires_at'))->placeholder(__('api.admin.tokens.no_expiry'))
                    ->formatStateUsing(fn ($state) => $state ? qalam_admin_date($state, false) : null)
                    ->color(fn ($state) => $state && Carbon::parse($state)->isPast() ? 'danger' : null)->sortable(),
                TextColumn::make('created_at')->label(__('api.admin.tokens.created_at'))->formatStateUsing(fn ($state) => qalam_admin_date($state))->sortable(),
            ])
            ->recordActions([
                Action::make('revoke')
                    ->label(__('api.admin.tokens.revoke'))
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (PersonalAccessToken $record) => $manager || (int) $record->tokenable_id === (int) auth()->id())
                    ->action(function (PersonalAccessToken $record) use ($manager) {
                        abort_unless($manager || (int) $record->tokenable_id === (int) auth()->id(), 403);
                        $record->delete();
                        Notification::make()->title(__('api.admin.tokens.revoked'))->success()->send();
                    }),
            ])
            ->emptyStateHeading(__('api.admin.tokens.empty'));
    }
}
