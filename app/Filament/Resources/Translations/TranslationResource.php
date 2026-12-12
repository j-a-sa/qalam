<?php

declare(strict_types=1);

namespace App\Filament\Resources\Translations;

use App\Core\Content\Translations;
use App\Filament\Resources\Pages\PageResource;
use App\Filament\Resources\Posts\PostResource;
use App\Filament\Resources\Translations\Pages\ListTranslations;
use App\Models\Post;
use App\Support\Locales;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class TranslationResource extends Resource
{
    protected static ?string $model = Post::class;

    protected static ?string $slug = 'content-translations';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-language';

    protected static ?int $navigationSort = 6;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.content');
    }

    public static function getNavigationLabel(): string
    {
        return __('content.translations.title');
    }

    public static function getModelLabel(): string
    {
        return __('content.translations.item');
    }

    public static function getPluralModelLabel(): string
    {
        return __('content.translations.title');
    }

    public static function canViewAny(): bool
    {
        return Locales::multilingual() && (auth()->user()?->can('posts.edit_any') ?? false);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function editUrl(Post $post): string
    {
        return $post->type === Post::TYPE_PAGE ? PageResource::getUrl('edit', ['record' => $post]) : PostResource::getUrl('edit', ['record' => $post]);
    }

    public static function missing(Post $post): array
    {
        $have = Translations::of($post, false)->keys()->all();

        return collect(Locales::editable())->except($have)->all();
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('content.translations.'.$key);

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('type', [Post::TYPE_POST, Post::TYPE_PAGE]))
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('title')->label($t('content_title'))->searchable()->limit(60)->weight('bold')
                    ->description(fn (Post $r) => $r->type === Post::TYPE_PAGE ? $t('type_page') : $t('type_post')),
                TextColumn::make('locale')->label($t('language'))->badge()->formatStateUsing(fn (string $state) => Locales::name($state)),
                TextColumn::make('translations')->label($t('title'))
                    ->state(fn (Post $r) => Translations::of($r, false)->except($r->locale)->map(fn (Post $p, $code) => Locales::name((string) $code).': '.$p->title)->values()->all() ?: [$t('missing')])
                    ->listWithLineBreaks()->color(fn (Post $r) => $r->translation_group ? null : 'gray'),
                TextColumn::make('status')->label($t('status'))->badge()->formatStateUsing(fn (string $state) => __('content.status.'.$state)),
            ])
            ->filters([
                SelectFilter::make('locale')->label($t('language'))->options(Locales::editable()),
                SelectFilter::make('type')->label($t('type'))->options([Post::TYPE_POST => $t('type_post'), Post::TYPE_PAGE => $t('type_page')]),
            ])
            ->recordActions([
                Action::make('translate')->label($t('translate'))->icon('heroicon-o-document-duplicate')->color('primary')
                    ->visible(fn (Post $r) => static::missing($r) !== [])
                    ->modalDescription($t('translate_help'))
                    ->schema(fn (Post $r) => [Select::make('locale')->label($t('translate_to'))->options(static::missing($r))->default(array_key_first(static::missing($r)))->required()->native(false)])
                    ->action(function (Post $r, array $data, Action $action) use ($t) {
                        $copy = Translations::duplicate($r, $data['locale'], auth()->id());
                        Notification::make()->title($t('created'))->success()->send();
                        $action->redirect(static::editUrl($copy));
                    }),
                Action::make('link')->label($t('link'))->icon('heroicon-o-link')->color('gray')
                    ->schema(fn (Post $r) => [
                        Select::make('translation')->label($t('link_to'))->required()->searchable()
                            ->getSearchResultsUsing(fn (string $search) => Post::query()->where('type', $r->type)->where('locale', '!=', $r->locale)
                                ->where('title', 'like', '%'.addcslashes($search, '%_\\').'%')->limit(30)->get()
                                ->mapWithKeys(fn (Post $p) => [$p->id => Locales::name($p->locale).': '.$p->title])->all())
                            ->getOptionLabelUsing(fn ($value) => Post::query()->find($value)?->title),
                    ])
                    ->action(function (Post $r, array $data) use ($t) {
                        $other = Post::query()->where('type', $r->type)->where('locale', '!=', $r->locale)->findOrFail($data['translation']);

                        if (Translations::link($r, $other)) {
                            Notification::make()->title($t('linked'))->success()->send();
                        }
                    }),
                Action::make('unlink')->label($t('unlink'))->icon('heroicon-o-scissors')->color('danger')
                    ->visible(fn (Post $r) => (bool) $r->translation_group)
                    ->requiresConfirmation()
                    ->action(function (Post $r) use ($t) {
                        Translations::unlink($r);
                        Notification::make()->title($t('unlinked'))->success()->send();
                    }),
                Action::make('edit')->label($t('edit'))->icon('heroicon-o-pencil-square')->color('gray')->iconButton()
                    ->url(fn (Post $r) => static::editUrl($r)),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListTranslations::route('/')];
    }
}
