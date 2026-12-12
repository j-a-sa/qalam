<?php

declare(strict_types=1);

namespace App\Filament\Resources\Posts;

use App\Core\Content\PostDuplicator;
use App\Filament\Resources\Concerns\HookedComponents;
use App\Filament\Resources\Pages\PageResource;
use App\Models\Post;
use App\Plugins\Hooks;
use App\Search\SearchService;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PostTable
{
    public static function configure(Table $table, string $type): Table
    {
        $page = $type === Post::TYPE_PAGE;
        $columns = array_values(array_filter([
            TextColumn::make('title')
                ->label(__('content.fields.title'))
                ->searchable(query: fn (Builder $query, string $search): Builder => self::search($query, $search))
                ->sortable()
                ->limit(60),
            TextColumn::make('status')
                ->label(__('content.fields.status'))
                ->badge()
                ->formatStateUsing(fn (string $state) => __('content.status.'.$state))
                ->color(fn (string $state) => match ($state) {
                    Post::PUBLISHED => 'success',
                    Post::SCHEDULED => 'warning',
                    Post::PRIVATE => 'info',
                    default => 'gray',
                }),
            TextColumn::make('locale')
                ->label(__('content.fields.locale'))
                ->formatStateUsing(fn (string $state) => config("qalam.locales.{$state}.name", $state))
                ->visibleFrom('md'),
            $type === Post::TYPE_POST
                ? TextColumn::make('categories.name')->label(__('content.categories.plural'))->badge()->limitList(2)->visibleFrom('md')
                : null,
            TextColumn::make('author.name')
                ->label(__('content.fields.author'))
                ->toggleable()
                ->visibleFrom('md'),
            TextColumn::make('published_at')
                ->label(__('content.fields.published_at'))
                ->formatStateUsing(fn ($state) => qalam_admin_date($state))
                ->sortable(),
            TextColumn::make('updated_at')
                ->label(__('content.fields.updated_at'))
                ->formatStateUsing(fn ($state) => qalam_admin_date($state))
                ->sortable()
                ->toggleable(isToggledHiddenByDefault: true),
            ...array_values((array) Hooks::applyFilters('admin.post_table.columns', [], $type)),
        ]));
        $filters = [
            SelectFilter::make('status')
                ->label(__('content.fields.status'))
                ->options(collect(Post::STATUSES)->mapWithKeys(fn (string $s) => [$s => __('content.status.'.$s)])->all()),
            SelectFilter::make('locale')
                ->label(__('content.fields.locale'))
                ->options(collect(config('qalam.locales'))->map(fn (array $l) => $l['name'])->all()),
            TrashedFilter::make(),
        ];
        $actions = [
            EditAction::make(),
            self::duplicateAction($type),
            ...array_values((array) Hooks::applyFilters('admin.post_table.actions', [], $type)),
            DeleteAction::make(),
            RestoreAction::make(),
        ];

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $page
                ? Hooks::applyTypedFilters(Builder::class, 'admin.pages.query', $query)
                : Hooks::applyTypedFilters(Builder::class, 'admin.posts.query', $query))
            ->columns(HookedComponents::columns($page
                ? Hooks::applyTypedFilters('array', 'admin.pages.columns', $columns, $table)
                : Hooks::applyTypedFilters('array', 'admin.posts.columns', $columns, $table)))
            ->filters(HookedComponents::filters($page
                ? Hooks::applyTypedFilters('array', 'admin.pages.filters', $filters, $table)
                : Hooks::applyTypedFilters('array', 'admin.posts.filters', $filters, $table)))
            ->recordActions(HookedComponents::actions($page
                ? Hooks::applyTypedFilters('array', 'admin.pages.actions', $actions, $table)
                : Hooks::applyTypedFilters('array', 'admin.posts.actions', $actions, $table)))
            ->toolbarActions(HookedComponents::actions($page
                ? Hooks::applyTypedFilters('array', 'admin.pages.bulk_actions', [], $table)
                : Hooks::applyTypedFilters('array', 'admin.posts.bulk_actions', [], $table)))
            ->defaultSort('updated_at', 'desc');
    }

    public static function duplicateAction(string $type): Action
    {
        return Action::make('duplicate')
            ->label(__('content.duplicate.action'))
            ->icon('heroicon-o-document-duplicate')
            ->color('gray')
            ->visible(fn (Post $record) => ! $record->trashed() && self::canDuplicate($record))
            ->action(function (Post $record) use ($type) {
                abort_unless(self::canDuplicate($record), 403);
                $copy = PostDuplicator::duplicate($record, auth()->id());
                Notification::make()->title(__('content.duplicate.done'))->success()->send();

                return redirect(($type === Post::TYPE_PAGE ? PageResource::class : PostResource::class)::getUrl('edit', ['record' => $copy]));
            });
    }

    private static function canDuplicate(Post $record): bool
    {
        $user = auth()->user();

        if (! $user || ! $user->can('update', $record)) {
            return false;
        }

        return $record->type === Post::TYPE_PAGE ? $user->can('pages.manage') : $user->can('posts.create');
    }

    private static function search(Builder $query, string $search): Builder
    {
        $like = '%'.addcslashes(trim($search), '%_\\').'%';
        $ids = app(SearchService::class)->adminIds($search, 1000);

        return $query->where(fn (Builder $q) => $q->where('posts.title', 'like', $like)->when($ids !== [], fn (Builder $q) => $q->orWhereIn('posts.id', $ids)));
    }
}
