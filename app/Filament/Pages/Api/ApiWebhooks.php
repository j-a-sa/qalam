<?php

declare(strict_types=1);

namespace App\Filament\Pages\Api;

use App\Api\Webhooks\UrlGuard;
use App\Api\Webhooks\Webhooks;
use App\Filament\Concerns\InAdminHub;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Throwable;
use UnitEnum;

class ApiWebhooks extends Page implements HasTable
{
    use InAdminHub, InteractsWithTable;

    protected static ?string $slug = 'api/webhooks';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-bolt';

    protected static ?int $navigationSort = 78;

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
        return __('api.admin.webhooks.title');
    }

    public function getTitle(): string
    {
        return __('api.admin.webhooks.title');
    }

    public function getSubheading(): ?string
    {
        return __('api.admin.webhooks.lead');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('create')
                ->label(__('api.admin.webhooks.create'))
                ->icon('heroicon-o-plus')
                ->schema($this->fields())
                ->action(function (array $data) {
                    abort_unless(static::canAccess(), 403);
                    Webhook::query()->create($this->clean($data) + ['user_id' => auth()->id()]);
                    Notification::make()->title(__('api.admin.saved'))->success()->send();
                }),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Webhook::query()->withCount([
                'deliveries as failed_count' => fn ($q) => $q->where('status', WebhookDelivery::FAILED),
            ]))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->label(__('api.admin.webhooks.name'))->weight('bold')->description(fn (Webhook $record) => $record->url)->searchable(['name', 'url']),
                TextColumn::make('events')->label(__('api.admin.webhooks.events'))->badge()->color('gray'),
                IconColumn::make('active')->label(__('api.admin.webhooks.active'))->boolean(),
                TextColumn::make('failed_count')->label(__('api.admin.webhooks.failed'))->badge()->color(fn ($state) => $state > 0 ? 'danger' : 'gray'),
                TextColumn::make('last_delivered_at')->label(__('api.admin.webhooks.last_delivered'))->placeholder('-')
                    ->formatStateUsing(fn ($state) => $state ? qalam_admin_date($state) : null),
            ])
            ->recordActions([
                Action::make('deliveries')
                    ->label(__('api.admin.webhooks.deliveries'))
                    ->icon('heroicon-o-queue-list')
                    ->color('gray')
                    ->modalHeading(fn (Webhook $record) => __('api.admin.webhooks.deliveries').': '.$record->name)
                    ->modalContent(fn (Webhook $record) => view('admin.api.webhook-deliveries', [
                        'deliveries' => $record->deliveries()->latest('id')->limit(25)->get(),
                    ]))
                    ->modalWidth('5xl')
                    ->modalSubmitAction(false),
                Action::make('ping')
                    ->label(__('api.admin.webhooks.ping'))
                    ->icon('heroicon-o-paper-airplane')
                    ->color('gray')
                    ->action(function (Webhook $record) {
                        abort_unless(static::canAccess(), 403);
                        Webhooks::send($record, 'ping', ['message' => __('api.admin.webhooks.ping_message')]);
                        Notification::make()->title(__('api.admin.webhooks.ping_sent'))->success()->send();
                    }),
                Action::make('secret')
                    ->label(__('api.admin.webhooks.secret'))
                    ->icon('heroicon-o-key')
                    ->color('gray')
                    ->modalContent(fn (Webhook $record) => view('admin.api.webhook-secret', ['secret' => (string) $record->secret]))
                    ->modalSubmitActionLabel(__('api.admin.webhooks.rotate'))
                    ->action(function (Webhook $record) {
                        abort_unless(static::canAccess(), 403);
                        $record->forceFill(['secret' => Webhook::newSecret()])->save();
                        Notification::make()->title(__('api.admin.webhooks.rotated'))->success()->send();
                    }),
                Action::make('edit')
                    ->label(__('api.admin.webhooks.edit'))
                    ->icon('heroicon-o-pencil-square')
                    ->fillForm(fn (Webhook $record) => $record->only(['name', 'url', 'events', 'active']))
                    ->schema($this->fields())
                    ->action(function (Webhook $record, array $data) {
                        abort_unless(static::canAccess(), 403);
                        $record->update($this->clean($data));
                        Notification::make()->title(__('api.admin.saved'))->success()->send();
                    }),
                DeleteAction::make(),
            ])
            ->emptyStateHeading(__('api.admin.webhooks.empty'));
    }

    public function redeliver(int $delivery): void
    {
        abort_unless(static::canAccess(), 403);
        $original = WebhookDelivery::query()->with('webhook')->findOrFail($delivery);
        Webhooks::send($original->webhook, $original->event, (array) ($original->payload['data'] ?? []));
        Notification::make()->title(__('api.admin.webhooks.redelivered'))->success()->send();
    }

    private function fields(): array
    {
        return [
            TextInput::make('name')->label(__('api.admin.webhooks.name'))->required()->maxLength(120),
            TextInput::make('url')
                ->label(__('api.admin.webhooks.url'))
                ->required()
                ->url()
                ->maxLength(2048)
                ->extraInputAttributes(['dir' => 'ltr'])
                ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) {
                    try {
                        UrlGuard::resolve((string) $value);
                    } catch (Throwable $e) {
                        $fail($e->getMessage());
                    }
                }),
            CheckboxList::make('events')->label(__('api.admin.webhooks.events'))->options(Webhooks::events())->columns(2)->required(),
            Toggle::make('active')->label(__('api.admin.webhooks.active'))->default(true),
        ];
    }

    private function clean(array $data): array
    {
        return [
            'name' => trim((string) $data['name']),
            'url' => trim((string) $data['url']),
            'events' => array_values(array_intersect((array) $data['events'], array_keys(Webhooks::events()))),
            'active' => (bool) ($data['active'] ?? true),
        ];
    }
}
