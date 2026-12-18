<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Core\Ai\Connection;
use App\Core\Content\CustomCode;
use App\Core\Content\DefaultCategory;
use App\Core\Content\Feed;
use App\Core\Dates\DateSettings;
use App\Core\Dates\QalamDate;
use App\Core\Settings\Settings;
use App\Core\System\ServerCapabilities;
use App\Core\Users\Registration;
use App\Filament\Actions\ChangeDomainAction;
use App\Models\Category;
use App\Models\Media;
use App\Models\Post;
use App\Support\Locales;
use BackedEnum;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\HtmlString;
use UnitEnum;

class SiteSettings extends Page
{
    protected static ?string $slug = 'settings';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    public const MAIL_TAB = 'mail';

    protected static ?int $navigationSort = 70;

    protected string $view = 'admin.site-settings';

    public ?array $data = [];

    public static function defaults(): array
    {
        return [
            'general' => [
                'site_title' => config('app.name'),
                'tagline' => null,
                'default_locale' => config('app.locale'),
                'logo' => null,
                'logo_light' => null,
                'favicon' => null,
                'footer_text' => null,
                'show_badge' => true,
                'admin_email' => null,
            ],
            'writing' => [
                'default_category' => null,
            ],
            'privacy' => [
                'page_id' => null,
            ],
            'media' => [
                'thumbnail_width' => Media::SIZES['thumbnail'][0],
                'thumbnail_height' => Media::SIZES['thumbnail'][1],
                'thumbnail_crop' => Media::SIZES['thumbnail'][2],
                'medium_width' => Media::SIZES['medium'][0],
                'medium_height' => Media::SIZES['medium'][1],
                'large_width' => Media::SIZES['large'][0],
                'large_height' => Media::SIZES['large'][1],
            ],
            'datetime' => [
                'calendar' => 'gregorian',
                'preset' => 'long',
                'custom_format' => null,
                'time_format' => '12',
                'numerals' => 'western',
                'timezone' => 'Asia/Riyadh',
                'first_day_of_week' => 'sunday',
            ],
            'reading' => [
                'front_page' => 'posts',
                'front_page_id' => null,
                'posts_page_id' => null,
                'related_posts' => 3,
                'posts_per_page' => \App\Http\Controllers\FrontendController::PER_PAGE,
                'feed_items' => Feed::DEFAULT_ITEMS,
                'feed_content' => Feed::EXCERPT,
            ],
            'users' => [
                'registration' => false,
                'default_role' => Registration::DEFAULT_ROLE,
            ],
            'seo' => [
                'meta_description' => null,
                'allow_indexing' => true,
            ],
            'mail' => [
                'mailer' => 'mail',
                'host' => null,
                'port' => 587,
                'encryption' => 'tls',
                'username' => null,
                'from_address' => null,
                'from_name' => null,
            ],
            'code' => [
                'head' => null,
                'head_where' => CustomCode::ALL,
                'head_pages' => null,
                'head_front' => false,
                'body_start' => null,
                'body_start_where' => CustomCode::ALL,
                'body_start_pages' => null,
                'body_start_front' => false,
                'body_end' => null,
                'body_end_where' => CustomCode::ALL,
                'body_end_pages' => null,
                'body_end_front' => false,
            ],
            Locales::SETTINGS => [
                'enabled' => [],
                'switcher' => 'header',
                'notice' => true,
                'suggest' => true,
                'translated_only' => false,
                'site_titles' => [],
                'taglines' => [],
                'descriptions' => [],
                'footers' => [],
            ],
        ];
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.system');
    }

    public static function getNavigationLabel(): string
    {
        return __('settings.title');
    }

    public function getTitle(): string
    {
        return __('settings.title');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.manage') ?? false;
    }

    protected function getHeaderActions(): array
    {
        return [ChangeDomainAction::make()];
    }

    public function mount(Settings $settings): void
    {
        $data = [];

        foreach (static::defaults() as $group => $values) {
            $data[$group] = array_merge($values, array_intersect_key($settings->group($group), $values));
        }

        $data['mail']['password'] = null;
        $data['writing']['default_category'] = DefaultCategory::category()?->id;
        $data['privacy']['page_id'] = array_key_exists((int) $data['privacy']['page_id'], $this->pageOptions()) ? (int) $data['privacy']['page_id'] : null;
        $data[Locales::SETTINGS] = Locales::normalize($data[Locales::SETTINGS], Locales::default());
        $data[Locales::SETTINGS]['enabled'] = Locales::enabled();

        $this->form->fill($data);
    }

    public function form(Schema $schema): Schema
    {
        $locales = collect(config('qalam.locales'))->map(fn (array $l) => $l['name'])->all();

        return $schema
            ->statePath('data')
            ->components([
                Tabs::make()->persistTabInQueryString()->tabs([
                    Tab::make(__('settings.tabs.general'))->icon('heroicon-o-home')->schema([
                        TextInput::make('general.site_title')->label(__('settings.general.site_title'))->required()->maxLength(120),
                        TextInput::make('general.tagline')->label(__('settings.general.tagline'))->maxLength(255),
                        TextInput::make('general.admin_email')->label(__('settings.general.admin_email'))->helperText(__('settings.general.admin_email_help'))
                            ->email()->maxLength(190)->extraInputAttributes(['dir' => 'ltr']),
                        Textarea::make('general.footer_text')->label(__('settings.general.footer_text'))->helperText(__('settings.general.footer_text_help'))->rows(2)->maxLength(500),
                        Toggle::make('general.show_badge')->label(__('settings.general.show_badge'))->helperText(__('settings.general.show_badge_help')),
                        Select::make('general.default_locale')->label(__('settings.general.default_locale'))->options($locales)->required()->native(false),
                        FileUpload::make('general.logo')
                            ->label(__('settings.general.logo'))
                            ->disk('uploads')->directory('branding')->visibility('public')
                            ->image()->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])->maxSize(2048),
                        FileUpload::make('general.logo_light')
                            ->label(__('settings.general.logo_light'))
                            ->helperText(__('settings.general.logo_light_help'))
                            ->disk('uploads')->directory('branding')->visibility('public')
                            ->image()->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])->maxSize(2048),
                        FileUpload::make('general.favicon')
                            ->label(__('settings.general.favicon'))
                            ->disk('uploads')->directory('branding')->visibility('public')
                            ->image()->acceptedFileTypes(['image/png', 'image/x-icon', 'image/vnd.microsoft.icon'])->maxSize(512),
                    ]),

                    Tab::make(__('settings.tabs.datetime'))->icon('heroicon-o-calendar-days')->schema([
                        Section::make()->columns(2)->schema([
                            Select::make('datetime.calendar')
                                ->label(__('settings.datetime.calendar'))
                                ->options([
                                    'gregorian' => __('settings.datetime.calendars.gregorian'),
                                    'hijri' => __('settings.datetime.calendars.hijri'),
                                    'both' => __('settings.datetime.calendars.both'),
                                ])
                                ->required()->live()->native(false),
                            Select::make('datetime.preset')
                                ->label(__('settings.datetime.format'))
                                ->options(fn (Get $get) => $this->presetOptions($get))
                                ->required()->live()->native(false),
                            TextInput::make('datetime.custom_format')
                                ->label(__('settings.datetime.custom_format'))
                                ->helperText(__('settings.datetime.custom_help'))
                                ->required(fn (Get $get) => $get('datetime.preset') === 'custom')
                                ->visible(fn (Get $get) => $get('datetime.preset') === 'custom')
                                ->regex('/^[dDMLyYEecGahHkKmsS\s\/\-.,:،\'"]+$/u')
                                ->maxLength(60)
                                ->live(onBlur: true)
                                ->extraInputAttributes(['dir' => 'ltr']),
                            Select::make('datetime.time_format')
                                ->label(__('settings.datetime.time_format'))
                                ->options(['12' => __('settings.datetime.time_12'), '24' => __('settings.datetime.time_24')])
                                ->required()->live()->native(false),
                            Select::make('datetime.numerals')
                                ->label(__('settings.datetime.numerals'))
                                ->options(['arabic' => __('settings.datetime.numerals_arabic'), 'western' => __('settings.datetime.numerals_western')])
                                ->required()->live()->native(false),
                            Select::make('datetime.timezone')
                                ->label(__('settings.datetime.timezone'))
                                ->options(array_combine(timezone_identifiers_list(), timezone_identifiers_list()))
                                ->searchable()->required()->live(),
                            Select::make('datetime.first_day_of_week')
                                ->label(__('settings.datetime.first_day'))
                                ->options([
                                    'saturday' => __('settings.datetime.days.saturday'),
                                    'sunday' => __('settings.datetime.days.sunday'),
                                    'monday' => __('settings.datetime.days.monday'),
                                ])
                                ->required()->native(false),
                        ]),
                        Section::make(__('settings.datetime.preview'))->schema([
                            TextEntry::make('preview_ar')
                                ->label('العربية')
                                ->state(fn (Get $get) => $this->preview($get, 'ar'))
                                ->extraAttributes(['dir' => 'rtl']),
                            TextEntry::make('preview_en')
                                ->label('English')
                                ->state(fn (Get $get) => $this->preview($get, 'en'))
                                ->extraAttributes(['dir' => 'ltr']),
                        ]),
                    ]),

                    Tab::make(__('settings.tabs.reading'))->icon('heroicon-o-book-open')->schema([
                        Radio::make('reading.front_page')
                            ->label(__('settings.reading.front_page'))
                            ->options(['posts' => __('settings.reading.latest_posts'), 'page' => __('settings.reading.static_page')])
                            ->descriptions(['posts' => __('settings.reading.latest_posts_help'), 'page' => __('settings.reading.static_page_help')])
                            ->required()
                            ->live(),
                        Section::make()->columns(2)->visible(fn (Get $get) => $get('reading.front_page') === 'page')->schema([
                            Select::make('reading.front_page_id')
                                ->label(__('settings.reading.front_page_id'))
                                ->options(fn () => $this->pageOptions())
                                ->searchable()
                                ->required(fn (Get $get) => $get('reading.front_page') === 'page')
                                ->live(),
                            Select::make('reading.posts_page_id')
                                ->label(__('settings.reading.posts_page_id'))
                                ->helperText(__('settings.reading.posts_page_help'))
                                ->options(fn (Get $get) => collect($this->pageOptions())->except([(int) $get('reading.front_page_id')])->all())
                                ->searchable()
                                ->different('reading.front_page_id'),
                        ]),
                        TextInput::make('reading.related_posts')
                            ->label(__('settings.reading.related_posts'))
                            ->helperText(__('settings.reading.related_posts_help'))
                            ->numeric()->integer()->minValue(0)->maxValue(\App\Core\Content\RelatedPosts::MAX)->required(),
                        TextInput::make('reading.posts_per_page')
                            ->label(__('settings.reading.posts_per_page'))
                            ->helperText(__('settings.reading.posts_per_page_help'))
                            ->numeric()->integer()->minValue(1)->maxValue(\App\Http\Controllers\FrontendController::MAX_PER_PAGE)->required(),
                        Section::make()->columns(2)->schema([
                            TextInput::make('reading.feed_items')->label(__('settings.reading.feed_items'))
                                ->numeric()->integer()->minValue(1)->maxValue(Feed::MAX_ITEMS)->required(),
                            Radio::make('reading.feed_content')->label(__('settings.reading.feed_content'))
                                ->options([Feed::EXCERPT => __('settings.reading.feed_excerpt'), Feed::FULL => __('settings.reading.feed_full')])->required(),
                        ]),
                    ]),

                    Tab::make(__('settings.tabs.writing'))->icon('heroicon-o-pencil-square')->schema([
                        Select::make('writing.default_category')->label(__('settings.writing.default_category'))->helperText(__('settings.writing.default_category_help'))
                            ->options(fn () => Category::query()->orderBy('name')->limit(500)->pluck('name', 'id')->all())
                            ->searchable(),
                    ]),

                    Tab::make(__('settings.tabs.languages'))->icon('heroicon-o-language')->schema($this->languageFields()),

                    Tab::make(__('settings.tabs.seo'))->icon('heroicon-o-magnifying-glass')->schema([
                        Textarea::make('seo.meta_description')->label(__('settings.seo.meta_description'))->rows(3)->maxLength(320),
                        Toggle::make('seo.allow_indexing')->label(__('settings.seo.allow_indexing')),
                    ]),

                    Tab::make(__('settings.tabs.media'))->icon('heroicon-o-photo')->schema([
                        TextEntry::make('media_help')->hiddenLabel()->state(__('settings.media.help')),
                        ...collect(['thumbnail', 'medium', 'large'])->map(fn (string $size) => Section::make(__('settings.media.'.$size))->columns(3)->schema(array_values(array_filter([
                            TextInput::make('media.'.$size.'_width')->label(__('settings.media.width'))->numeric()->integer()->minValue(16)->maxValue(10000)->required()->suffix('px'),
                            TextInput::make('media.'.$size.'_height')->label(__('settings.media.height'))->numeric()->integer()->minValue(16)->maxValue(10000)->required()->suffix('px'),
                            $size === 'thumbnail' ? Toggle::make('media.thumbnail_crop')->label(__('settings.media.crop'))->inline(false) : null,
                        ]))))->all(),
                    ]),

                    Tab::make(__('settings.tabs.privacy'))->icon('heroicon-o-shield-check')->schema([
                        Select::make('privacy.page_id')->label(__('settings.privacy.page_id'))->helperText(__('settings.privacy.page_id_help'))
                            ->options(fn () => $this->pageOptions())->searchable(),
                    ]),

                    Tab::make(__('settings.tabs.users'))->icon('heroicon-o-user-plus')->schema([
                        Toggle::make('users.registration')->label(__('settings.users.registration'))->helperText(__('settings.users.registration_help'))->live(),
                        Select::make('users.default_role')->label(__('settings.users.default_role'))->helperText(__('settings.users.default_role_help'))
                            ->options(fn () => Registration::roles())->required()->native(false)
                            ->visible(fn (Get $get) => (bool) $get('users.registration')),
                        TextEntry::make('users_link')->label(__('settings.users.link'))
                            ->state(fn () => filament()->getRegistrationUrl())->url(fn () => filament()->getRegistrationUrl(), shouldOpenInNewTab: true)
                            ->visible(fn (Get $get) => (bool) $get('users.registration')),
                    ]),

                    Tab::make(__('settings.tabs.mail'))->key(self::MAIL_TAB, isInheritable: false)->icon('heroicon-o-envelope')->columns(2)->schema([
                        Select::make('mail.mailer')
                            ->label(__('settings.mail.mailer'))
                            ->options(['smtp' => 'SMTP', 'mail' => __('settings.mail.php_mail'), 'log' => __('settings.mail.log')])
                            // The stored value stays "mail"; it uses Laravel's sendmail transport (proc_open).
                            ->helperText(fn (Get $get) => $get('mail.mailer') !== 'mail' ? null : (ServerCapabilities::procOpenAvailable()
                                ? __('settings.mail.sendmail_help')
                                : new HtmlString('<span style="color:rgb(220,38,38);font-weight:600">'.e(__('settings.mail.sendmail_unavailable')).'</span>')))
                            ->required()->live()->native(false),
                        TextInput::make('mail.host')->label(__('settings.mail.host'))->visible(fn (Get $get) => $get('mail.mailer') === 'smtp')->required(fn (Get $get) => $get('mail.mailer') === 'smtp')->extraInputAttributes(['dir' => 'ltr']),
                        TextInput::make('mail.port')->label(__('settings.mail.port'))->numeric()->visible(fn (Get $get) => $get('mail.mailer') === 'smtp'),
                        Select::make('mail.encryption')->label(__('settings.mail.encryption'))->options(['tls' => 'TLS', 'ssl' => 'SSL', 'none' => __('settings.mail.none')])->visible(fn (Get $get) => $get('mail.mailer') === 'smtp')->native(false),
                        TextInput::make('mail.username')->label(__('settings.mail.username'))->visible(fn (Get $get) => $get('mail.mailer') === 'smtp')->extraInputAttributes(['dir' => 'ltr']),
                        TextInput::make('mail.password')->label(__('settings.mail.password'))->password()->revealable()->helperText(__('settings.mail.password_help'))->visible(fn (Get $get) => $get('mail.mailer') === 'smtp'),
                        TextInput::make('mail.from_address')->label(__('settings.mail.from_address'))->email()->extraInputAttributes(['dir' => 'ltr']),
                        TextInput::make('mail.from_name')->label(__('settings.mail.from_name')),
                    ]),

                    Tab::make(__('settings.tabs.ai'))->icon('heroicon-o-sparkles')->visible(fn () => Connection::inUse() || Connection::configured())->schema([
                        TextInput::make('ai_key')->label(__('settings.ai.key'))->password()->revealable()->maxLength(300)
                            ->extraInputAttributes(['dir' => 'ltr', 'autocomplete' => 'off'])
                            ->helperText(fn () => __('settings.ai.help').' '.(Connection::configured() ? __('settings.ai.key_saved') : __('settings.ai.key_help'))),
                    ]),

                    Tab::make(__('settings.tabs.code'))->icon('heroicon-o-code-bracket')->visible(fn () => CustomCode::available())->schema([
                        Section::make()->description(__('settings.code.help'))->schema([
                            Textarea::make('code.head')->label(__('settings.code.head'))->helperText(__('settings.code.head_help'))->rows(6)->maxLength(CustomCode::MAX)->extraInputAttributes(['dir' => 'ltr', 'style' => 'font-family:monospace']),
                            ...$this->codeScope('head'),
                            Textarea::make('code.body_start')->label(__('settings.code.body_start'))->helperText(__('settings.code.body_start_help'))->rows(4)->maxLength(CustomCode::MAX)->extraInputAttributes(['dir' => 'ltr', 'style' => 'font-family:monospace']),
                            ...$this->codeScope('body_start'),
                            Textarea::make('code.body_end')->label(__('settings.code.body_end'))->helperText(__('settings.code.body_end_help'))->rows(6)->maxLength(CustomCode::MAX)->extraInputAttributes(['dir' => 'ltr', 'style' => 'font-family:monospace']),
                            ...$this->codeScope('body_end'),
                        ]),
                    ]),
                ]),
            ]);
    }

    public function save(Settings $settings): void
    {
        abort_unless(static::canAccess(), 403);

        $state = $this->form->getState();
        $values = [];

        foreach (static::defaults() as $group => $defaults) {
            if ($group === 'code' && ! CustomCode::available()) {
                continue;
            }

            foreach (array_keys($defaults) as $key) {
                $values["{$group}.{$key}"] = $state[$group][$key] ?? null;
            }
        }

        if ($values['writing.default_category'] !== null && ! Category::query()->whereKey($values['writing.default_category'])->exists()) {
            $values['writing.default_category'] = null;
        }

        if ($values['privacy.page_id'] !== null && ! array_key_exists((int) $values['privacy.page_id'], $this->pageOptions())) {
            $values['privacy.page_id'] = null;
        }

        if (! array_key_exists((string) $values['users.default_role'], Registration::roles())) {
            $values['users.default_role'] = Registration::DEFAULT_ROLE;
        }

        if (filled($state['mail']['password'] ?? null)) {
            $values['mail.password'] = Crypt::encryptString($state['mail']['password']);
        }

        $languages = $this->languageValues($settings, (array) ($state[Locales::SETTINGS] ?? []), (string) ($state['general']['default_locale'] ?? Locales::default()));

        $this->refuseLanguagesTakenByPages(array_slice($languages['enabled'], 1));

        foreach ($languages as $key => $value) {
            $values[Locales::SETTINGS.'.'.$key] = $value;
        }

        $settings->setMany($values);
        Connection::save(is_string($state['ai_key'] ?? null) ? $state['ai_key'] : null);

        $this->data['mail']['password'] = null;
        $this->data['ai_key'] = null;
        $this->data[Locales::SETTINGS]['enabled'] = $languages['enabled'];

        Notification::make()->title(__('settings.saved'))->success()->send();

        if (($state['mail']['mailer'] ?? null) === 'mail' && ! ServerCapabilities::procOpenAvailable()) {
            Notification::make()->title(__('settings.mail.sendmail_unavailable'))->warning()->persistent()->send();
        }
    }

    private function languageFields(): array
    {
        $names = collect(Locales::all())->map(fn ($locale, $code) => Locales::name((string) $code))->all();
        $chosen = fn (Get $get): array => array_values(array_unique([...array_map('strval', (array) $get('languages.enabled')), (string) $get('general.default_locale')]));
        $multilingual = fn (Get $get): bool => count(array_intersect($chosen($get), array_map('strval', array_keys($names)))) > 1;
        $identity = [];

        foreach ($names as $code => $name) {
            $shown = fn (Get $get): bool => in_array((string) $code, $chosen($get), true);
            $identity[] = TextInput::make('languages.site_titles.'.$code)->label(__('settings.languages.site_title', ['language' => $name]))
                ->maxLength(120)->visible($shown)->extraInputAttributes(['dir' => Locales::dir((string) $code)]);
            $identity[] = TextInput::make('languages.taglines.'.$code)->label(__('settings.languages.tagline', ['language' => $name]))
                ->maxLength(255)->visible($shown)->extraInputAttributes(['dir' => Locales::dir((string) $code)]);
            $identity[] = Textarea::make('languages.descriptions.'.$code)->label(__('settings.languages.description', ['language' => $name]))
                ->rows(2)->maxLength(320)->visible($shown)->extraInputAttributes(['dir' => Locales::dir((string) $code)]);
            $identity[] = Textarea::make('languages.footers.'.$code)->label(__('settings.languages.footer', ['language' => $name]))
                ->rows(2)->maxLength(500)->visible($shown)->extraInputAttributes(['dir' => Locales::dir((string) $code)]);
        }

        return [
            Section::make()->description(__('settings.languages.help'))->schema([
                CheckboxList::make('languages.enabled')->label(__('settings.languages.enabled'))->helperText(__('settings.languages.enabled_help'))
                    ->options($names)->columns(2)->live(),
            ]),
            Section::make()->columns(2)->visible($multilingual)->schema([
                Select::make('languages.switcher')->label(__('settings.languages.switcher'))
                    ->options(collect(Locales::SWITCHER_POSITIONS)->mapWithKeys(fn (string $position) => [$position => __('settings.languages.switcher_'.$position)])->all())
                    ->selectablePlaceholder(false)->required()->native(false),
                Toggle::make('languages.translated_only')->label(__('settings.languages.translated_only'))->helperText(__('settings.languages.translated_only_help')),
                Toggle::make('languages.notice')->label(__('settings.languages.notice')),
                Toggle::make('languages.suggest')->label(__('settings.languages.suggest'))->helperText(__('settings.languages.suggest_help')),
            ]),
            Section::make(__('settings.languages.identity'))->description(__('settings.languages.identity_help'))->columns(2)->visible($multilingual)->schema($identity),
        ];
    }

    private function refuseLanguagesTakenByPages(array $prefixes): void
    {
        $new = array_values(array_diff($prefixes, Locales::prefixed()));
        $page = $new === [] ? null : Post::query()->ofType(Post::TYPE_PAGE)->whereIn('slug', $new)->first(['id', 'title', 'slug']);

        if ($page) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'data.languages.enabled' => __('settings.languages.slug_taken', ['language' => Locales::name($page->slug), 'page' => $page->title, 'slug' => $page->slug]),
            ]);
        }
    }

    private function languageValues(Settings $settings, array $state, string $default): array
    {
        $stored = $settings->group(Locales::SETTINGS);
        $merged = array_replace($stored, $state);

        foreach (['site_titles', 'taglines', 'descriptions', 'footers'] as $texts) {
            $merged[$texts] = array_replace((array) ($stored[$texts] ?? []), (array) ($state[$texts] ?? []));
        }

        return Locales::normalize($merged, Locales::exists($default) ? $default : Locales::default());
    }

    private function codeScope(string $slot): array
    {
        $chosen = fn (Get $get) => in_array($get("code.{$slot}_where"), [CustomCode::ONLY, CustomCode::EXCEPT], true);

        return [
            Select::make("code.{$slot}_where")->label(__('settings.code.where'))
                ->options([
                    CustomCode::ALL => __('settings.code.where_all'),
                    CustomCode::ONLY => __('settings.code.where_only'),
                    CustomCode::EXCEPT => __('settings.code.where_except'),
                ])
                ->default(CustomCode::ALL)->selectablePlaceholder(false)->required()->native(false)->live(),
            Textarea::make("code.{$slot}_pages")->label(__('settings.code.pages'))->helperText(__('settings.code.pages_help'))
                ->rows(3)->maxLength(5000)->visible($chosen)->extraInputAttributes(['dir' => 'ltr', 'style' => 'font-family:monospace']),
            Toggle::make("code.{$slot}_front")->label(__('settings.code.front'))->helperText(__('settings.code.front_help'))->visible($chosen),
        ];
    }

    private function pageOptions(): array
    {
        return Post::query()->ofType(Post::TYPE_PAGE)->where('status', Post::PUBLISHED)->orderBy('title')->limit(500)
            ->get(['id', 'title', 'locale'])
            ->mapWithKeys(fn (Post $p) => [$p->id => $p->title.(count(config('qalam.locales')) > 1 ? ' ('.$p->locale.')' : '')])
            ->all();
    }

    private function presetOptions(Get $get): array
    {
        $options = [];

        foreach (array_keys(DateSettings::PRESETS) as $preset) {
            $options[$preset] = $preset === 'custom'
                ? __('settings.datetime.presets.custom')
                : $this->sample($get, ['preset' => $preset, 'calendar' => 'gregorian']);
        }

        return $options;
    }

    private function preview(Get $get, string $locale): string
    {
        return $this->sample($get, [], $locale, true);
    }

    private function sample(Get $get, array $overrides, ?string $locale = null, bool $withTime = false): string
    {
        $settings = DateSettings::fromArray(array_merge((array) $get('datetime'), $overrides));

        try {
            return app(QalamDate::class)->format(now(), $withTime, $locale, $settings);
        } catch (\Throwable) {
            return '—';
        }
    }
}
