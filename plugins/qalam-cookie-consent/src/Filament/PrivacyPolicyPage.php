<?php

namespace QalamCookieConsent\Filament;

use App\Filament\Concerns\InAdminHub;
use App\Models\Post;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use QalamCookieConsent\PrivacyPolicy;
use UnitEnum;

class PrivacyPolicyPage extends Page
{
    use InAdminHub;

    protected static ?string $slug = 'qalam-privacy-policy';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shield-check';

    protected static ?int $navigationSort = 35;

    protected string $view = 'qalam-cookie-consent::privacy';

    public ?array $data = [];

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.site');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-cookie-consent::messages.privacy_title');
    }

    public function getTitle(): string
    {
        return __('qalam-cookie-consent::messages.privacy_title');
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->can('settings.manage') && $user->can('pages.manage');
    }

    protected static function guard(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function mount(): void
    {
        static::guard();
        $this->form->fill(PrivacyPolicy::defaults());
    }

    public function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-cookie-consent::messages.privacy_'.$key);

        return $schema
            ->statePath('data')
            ->components([
                Section::make()->columns(2)->schema([
                    TextInput::make('business')->label($t('business'))->required()->maxLength(150),
                    TextInput::make('email')->label($t('email'))->email()->required()->maxLength(190)->extraInputAttributes(['dir' => 'ltr']),
                    Textarea::make('address')->label($t('address'))->rows(2)->maxLength(300)->columnSpanFull(),
                    Radio::make('country')->label($t('country'))->required()->live()
                        ->options(['sa' => $t('country_sa'), 'other' => $t('country_other')]),
                    TextInput::make('country_name')->label($t('country_name'))->maxLength(80)->visible(fn (Get $get) => $get('country') === 'other'),
                ]),
                Section::make()->columns(2)->schema([
                    CheckboxList::make('collects')->label($t('collects'))->helperText($t('collects_help'))->columns(2)->columnSpanFull()
                        ->options(collect(PrivacyPolicy::COLLECTS)->mapWithKeys(fn (string $item) => [$item => $t('collect_'.$item)])->all()),
                    TextInput::make('processors')->label($t('processors'))->helperText($t('processors_help'))->maxLength(300),
                    Select::make('retention')->label($t('retention'))->required()->native(false)->selectablePlaceholder(false)
                        ->options(collect(PrivacyPolicy::RETENTION)->mapWithKeys(fn (string $period) => [$period => $period === 'law' ? $t('retention_law') : __('qalam-cookie-consent::messages.pp.period_'.$period)])->all()),
                ]),
            ]);
    }

    /** @return array{services: list<string>, pages: array<string, Post>} */
    public function overview(): array
    {
        return ['services' => PrivacyPolicy::services(), 'pages' => PrivacyPolicy::pages()];
    }

    public function generateAction(): Action
    {
        $t = fn (string $key, array $replace = []) => __('qalam-cookie-consent::messages.privacy_'.$key, $replace);
        $existing = fn () => PrivacyPolicy::pages() !== [];

        return Action::make('generate')
            ->label(fn () => $existing() ? $t('update') : $t('generate'))
            ->icon('heroicon-o-document-text')
            ->requiresConfirmation(fn () => $existing())
            ->modalHeading($t('update'))
            ->modalDescription(fn () => $t('update_confirm', ['pages' => implode(', ', array_map(fn (Post $post) => $post->title.' ('.$post->locale.')', PrivacyPolicy::pages()))]))
            ->action(function () use ($t) {
                static::guard();
                $updating = PrivacyPolicy::pages() !== [];
                PrivacyPolicy::generate($this->form->getState(), auth()->id());

                Notification::make()->title($updating ? $t('updated') : $t('generated'))->body($t('disclaimer'))->success()->send();
            });
    }
}
