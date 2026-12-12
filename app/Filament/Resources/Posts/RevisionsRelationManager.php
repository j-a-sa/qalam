<?php

declare(strict_types=1);

namespace App\Filament\Resources\Posts;

use App\Models\Post;
use App\Models\PostRevision;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class RevisionsRelationManager extends RelationManager
{
    protected static string $relationship = 'revisions';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('content.revisions.title');
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('content.revisions.saved_at'))
                    ->formatStateUsing(fn ($state) => qalam_admin_date($state)),
                TextColumn::make('user.name')->label(__('content.fields.author')),
                TextColumn::make('title')->label(__('content.fields.title'))->limit(60),
            ])
            ->defaultSort('id', 'desc')
            ->modelLabel(__('content.revisions.model'))
            ->pluralModelLabel(__('content.revisions.title'))
            ->emptyStateHeading(__('content.revisions.empty'))
            ->emptyStateDescription(__('content.revisions.empty_help'))
            ->emptyStateIcon('heroicon-o-clock')
            ->recordActions([
                Action::make('restore')
                    ->label(__('content.revisions.restore'))
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->requiresConfirmation()
                    // Restoring changes the live text of a published post, so it needs publish rights too.
                    ->authorize(fn () => auth()->user()?->can('update', $this->getOwnerRecord())
                        && ($this->getOwnerRecord()->status !== Post::PUBLISHED || auth()->user()->can('publish', [Post::class, $this->getOwnerRecord(), $this->getOwnerRecord()->type])))
                    ->action(function (PostRevision $record) {
                        /** @var Post $post */
                        $post = $this->getOwnerRecord();
                        $post->restoreRevision($record);

                        Notification::make()->title(__('content.revisions.restored'))->success()->send();

                        $this->redirect(request()->header('Referer') ?? url()->previous());
                    }),
            ]);
    }
}
