<?php

declare(strict_types=1);

namespace App\Filament\Resources\Posts;

use App\Content\ContentTypes;
use App\Core\Content\CustomCode;
use App\Filament\Resources\Concerns\HookedComponents;
use App\Models\Media;
use App\Models\Post;
use App\Models\Tag;
use App\Plugins\Hooks;
use App\Themes\ThemeManager;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class PostForm
{
    public static function configure(Schema $schema, string $type): Schema
    {
        $components = [
            Group::make([
                Section::make()->schema([
                    TextInput::make('title')
                        ->label(__('content.fields.title'))
                        ->required()
                        ->maxLength(255),
                    TextInput::make('slug')
                        ->label(__('content.fields.slug'))
                        ->helperText(__('content.help.slug'))
                        ->maxLength(190)
                        ->rule(fn (?Post $record) => function (string $attribute, mixed $value, \Closure $fail) use ($type, $record) {
                            if ($type !== Post::TYPE_PAGE || ! is_string($value)) {
                                return;
                            }

                            $slug = \App\Core\Arabic\ArabicText::slug($value);
                            $kept = $record !== null && $slug === $record->slug;

                            if ($kept ? \App\Core\Content\ReservedSlugs::isAnswered($slug) : \App\Core\Content\ReservedSlugs::isReserved($slug)) {
                                $fail(__('content.help.slug_reserved'));
                            }
                        }),
                    BlockPicker::apply(RichEditor::make('content'))
                        ->label(__('content.fields.content'))
                        ->json()
                        ->fileAttachmentsDisk('uploads')
                        ->fileAttachmentsDirectory('editor/'.now()->format('Y/m'))
                        ->fileAttachmentsVisibility('public')
                        ->toolbarButtons([
                            ['bold', 'italic', 'underline', 'strike', 'link', 'highlight'],
                            ['h2', 'h3', 'h4'],
                            ['alignStart', 'alignCenter', 'alignEnd'],
                            ['blockquote', 'codeBlock', 'bulletList', 'orderedList', 'horizontalRule'],
                            ['customBlocks', 'table', 'attachFiles', 'details', 'grid'],
                            ['undo', 'redo'],
                        ])
                        ->extraInputAttributes(fn (Get $get) => ['dir' => qalam_dir($get('locale') ?? app()->getLocale())])
                        ->visible(fn (Get $get, ?Post $record) => self::supports($type, 'editor', $get, $record))
                        ->columnSpanFull(),
                    Textarea::make('excerpt')
                        ->label(__('content.fields.excerpt'))
                        ->rows(3)
                        ->maxLength(1000)
                        ->visible(fn (Get $get, ?Post $record) => self::supports($type, 'excerpt', $get, $record)),
                ]),
                ...array_values((array) Hooks::applyFilters('admin.post_form.main', [], $type)),
                Section::make(__('content.sections.seo'))
                    ->collapsible()
                    ->collapsed()
                    ->schema([
                        TextInput::make('meta_title')->label(__('content.fields.meta_title'))->maxLength(70),
                        Textarea::make('meta_description')->label(__('content.fields.meta_description'))->rows(2)->maxLength(320),
                        Select::make('og_image_id')
                            ->label(__('content.fields.og_image'))
                            ->relationship('ogImage', 'original_name', fn (Builder $query) => $query->where('mime', 'like', 'image/%'))
                            ->searchable()
                            ->preload(),
                        Toggle::make('noindex')->label(__('content.fields.noindex')),
                    ]),
                Section::make(__('content.sections.custom_code'))
                    ->description(__('content.custom_code.help'))
                    ->collapsible()
                    ->collapsed()
                    ->visible(fn () => CustomCode::canEdit())
                    ->schema([
                        Textarea::make('custom_code.head')->label(__('content.custom_code.head'))->rows(4)->maxLength(CustomCode::MAX)->extraInputAttributes(['dir' => 'ltr', 'style' => 'font-family:monospace']),
                        Textarea::make('custom_code.body_end')->label(__('content.custom_code.body_end'))->rows(4)->maxLength(CustomCode::MAX)->extraInputAttributes(['dir' => 'ltr', 'style' => 'font-family:monospace']),
                    ]),
            ])->columnSpan(2),

            Group::make([
                Section::make(__('content.sections.publish'))->schema([
                    Select::make('status')
                        ->label(__('content.fields.status'))
                        ->options(fn (?Post $record) => static::statusOptions($record, $type))
                        ->default(Post::DRAFT)
                        ->required()
                        ->live()
                        ->native(false),
                    DateTimePicker::make('published_at')
                        ->label(__('content.fields.published_at'))
                        ->seconds(false)
                        ->required(fn (Get $get) => $get('status') === Post::SCHEDULED)
                        ->helperText(fn (Get $get) => $get('status') === Post::SCHEDULED && ! \App\Core\System\SchedulerHeartbeat::healthy()
                            ? __('content.scheduler_stale')
                            : null),
                    Select::make('locale')
                        ->label(__('content.fields.locale'))
                        ->options(fn (?Post $record) => \App\Support\Locales::editable() + ($record && \App\Support\Locales::exists((string) $record->locale) ? [$record->locale => \App\Support\Locales::name($record->locale)] : []))
                        ->default(fn () => \App\Support\Locales::default())
                        ->required()
                        ->live()
                        ->native(false)
                        ->dehydratedWhenHidden()
                        ->visible(fn (?Post $record) => \App\Support\Locales::multilingual() || ($record && $record->locale !== \App\Support\Locales::default())),
                    Select::make('direction')
                        ->label(__('content.fields.direction'))
                        ->options(['rtl' => __('content.direction.rtl'), 'ltr' => __('content.direction.ltr')])
                        ->placeholder(__('content.direction.auto'))
                        ->native(false),
                ]),

                ...(in_array($type, [Post::TYPE_POST, ContentTypes::ENTRY], true) ? [
                    Section::make(__('content.sections.taxonomies'))->schema([
                        Select::make('categories')
                            ->label(__('content.categories.plural'))
                            ->relationship('categories', 'name')
                            ->multiple()
                            ->preload()
                            ->searchable()
                            ->visible(fn (Get $get, ?Post $record) => self::supports($type, 'categories', $get, $record)),
                        Select::make('tags')
                            ->label(__('content.tags.plural'))
                            ->relationship('tags', 'name')
                            ->multiple()
                            ->searchable()
                            ->visible(fn (Get $get, ?Post $record) => self::supports($type, 'tags', $get, $record))
                            // Only users who may manage tags can add new ones from the post form.
                            ->createOptionForm(Gate::allows('create', Tag::class) ? [
                                TextInput::make('name')->label(__('content.fields.name'))->required()->maxLength(120),
                            ] : null)
                            ->createOptionAction(fn (Action $action) => $action->authorize(fn () => Gate::allows('create', Tag::class))),
                    ]),
                ] : []),

                ...($type === Post::TYPE_PAGE ? [
                    Section::make(__('content.sections.page'))->schema([
                        Select::make('parent_id')
                            ->label(__('content.fields.parent'))
                            ->relationship('parent', 'title', fn (Builder $query, ?Post $record) => $query->where('type', Post::TYPE_PAGE)->when($record, fn (Builder $q) => $q->whereKeyNot($record->getKey())))
                            ->searchable()
                            ->preload(),
                        Select::make('template')
                            ->label(__('content.fields.template'))
                            ->placeholder(__('content.page_templates.default'))
                            ->helperText(__('content.page_templates.help'))
                            ->options(function (?Post $record) {
                                $options = app(ThemeManager::class)->active()->pageTemplates();

                                // Keep a value set earlier, e.g. for a theme that is no longer active.
                                if ($record?->template && ! isset($options[$record->template])) {
                                    $options[$record->template] = $record->template;
                                }

                                return $options;
                            }),
                        TextInput::make('menu_order')->label(__('content.fields.menu_order'))->numeric()->default(0),
                    ])->visible(fn (Get $get, ?Post $record) => self::supports($type, 'categories', $get, $record) || self::supports($type, 'tags', $get, $record)),
                ] : []),

                ...array_values((array) Hooks::applyFilters('admin.post_form.side', [], $type)),

                Section::make(__('content.fields.featured_image'))->schema([
                    Select::make('featured_media_id')
                        ->label(__('content.fields.featured_image'))
                        ->hiddenLabel()
                        ->relationship('featuredMedia', 'original_name', fn (Builder $query) => $query->where('mime', 'like', 'image/%'))
                        ->getOptionLabelFromRecordUsing(fn (Media $record) => $record->altText() ?: $record->original_name)
                        ->searchable()
                        ->preload(),
                ])->visible(fn (Get $get, ?Post $record) => self::supports($type, 'thumbnail', $get, $record)),
            ])->columnSpan(1),
        ];

        return $schema
            ->columns(3)
            ->components(HookedComponents::schema($type === Post::TYPE_PAGE
                ? Hooks::applyTypedFilters('array', 'admin.pages.form', $components, $schema)
                : Hooks::applyTypedFilters('array', 'admin.posts.form', $components, $schema)));
    }

    public static function supports(string $type, string $feature, Get $get, ?Post $record): bool
    {
        if ($type !== ContentTypes::ENTRY) {
            return true;
        }

        $entryType = $record?->type ?? $get('type');

        return ! is_string($entryType) || ContentTypes::type($entryType) === null || ContentTypes::allows($entryType, $feature);
    }

    public static function statusOptions(?Post $record, string $type = Post::TYPE_POST): array
    {
        $options = [
            Post::DRAFT => __('content.status.draft'),
            Post::PRIVATE => __('content.status.private'),
        ];

        if (Gate::allows('publish', [Post::class, $record, $type])) {
            $options[Post::SCHEDULED] = __('content.status.scheduled');
            $options[Post::PUBLISHED] = __('content.status.published');
        }

        return $options;
    }
}
