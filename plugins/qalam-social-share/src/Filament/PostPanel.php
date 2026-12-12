<?php

namespace QalamSocialShare\Filament;

use App\Models\Post;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Illuminate\Support\Facades\Gate;
use QalamSocialShare\Auto\Channels;
use QalamSocialShare\Auto\Composer;
use QalamSocialShare\Auto\Outbox;
use QalamSocialShare\Models\Account;
use QalamSocialShare\Models\PostOption;
use QalamSocialShare\Plugin;

/**
 * The "share to social networks" section in the post editor's side column. Only users who may publish
 * the post see it or can change it: posting to the site's accounts is part of publishing.
 */
final class PostPanel
{
    public const STATE = 'qalam_social_share';

    public const AGAIN = 'qalamSocialShareAgain';

    public const ACTIONS = 'qalamSocialShareActions';

    public static function section(string $type): Section
    {
        $t = fn (string $key, array $replace = []) => __('qalam-social-share::auto.panel.'.$key, $replace);

        return Section::make($t('title'))
            ->collapsible()
            ->collapsed(fn (string $operation) => $operation === 'create')
            ->visible(fn (?Post $record) => self::allowed($record, $type))
            ->schema([
                Group::make([
                    CheckboxList::make('networks')->label($t('networks'))->options(fn () => self::options()),
                    Textarea::make('message')->label($t('message'))->helperText($t('message_help', ['placeholders' => implode(' ', Composer::PLACEHOLDERS)]))->rows(3)->maxLength(Composer::CUSTOM_MAX),
                    DateTimePicker::make('share_at')->label($t('share_at'))->helperText($t('share_at_help'))->seconds(false),
                ])
                    ->statePath(self::STATE)
                    ->dehydrated(false)
                    ->afterStateHydrated(fn (Group $component, ?Post $record) => $component->state(self::state($record)))
                    ->saveRelationshipsUsing(function (Post $record, ?array $state) use ($type) {
                        if (self::allowed($record, $type)) {
                            Outbox::apply($record, (array) $state);
                        }
                    }),
                StatusPanel::make(),
                Actions::make([self::again($type)])->key(self::ACTIONS),
            ]);
    }

    public static function again(string $type): Action
    {
        $t = fn (string $key, array $replace = []) => __('qalam-social-share::auto.panel.'.$key, $replace);

        return Action::make(self::AGAIN)
            ->label($t('again'))
            ->icon('heroicon-o-arrow-path')
            ->color('gray')
            ->requiresConfirmation()
            ->modalDescription($t('again_confirm'))
            ->visible(fn (?Post $record) => $record !== null && self::allowed($record, $type) && Outbox::shareable($record))
            ->action(function (?Post $record) use ($t, $type) {
                abort_unless($record !== null && self::allowed($record, $type), 403);

                if (Outbox::cooling($record)) {
                    Notification::make()->title($t('again_wait', ['minutes' => Outbox::AGAIN_MINUTES]))->warning()->send();

                    return;
                }

                $count = Outbox::again($record);

                $count > 0
                    ? Notification::make()->title(trans_choice('qalam-social-share::auto.panel.again_queued', $count, ['count' => $count]))->success()->send()
                    : Notification::make()->title($t('again_none'))->warning()->send();
            });
    }

    /** Whether the signed-in user may decide where this post is shared: they must be able to publish it. */
    public static function allowed(?Post $record, string $type): bool
    {
        $plugin = Plugin::current();

        if (! $plugin || Outbox::off() || ! in_array($record?->type ?? $type, Outbox::types($plugin), true) || $record?->trashed()) {
            return false;
        }

        return auth()->check() && Gate::allows('publish', [Post::class, $record?->exists ? $record : null, $type]) && Outbox::accounts()->isNotEmpty();
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return Outbox::accounts()
            ->map(fn (Account $account) => (Channels::get($account->network)?->label() ?? $account->network)
                .(filled($account->name) ? ' ('.$account->name.')' : '')
                .($account->usable() ? '' : ' — '.__('qalam-social-share::auto.status.reconnect')))
            ->all();
    }

    /** @return array{networks: list<string>, message: ?string, share_at: ?string} */
    public static function state(?Post $record): array
    {
        $options = $record?->exists ? PostOption::query()->find($record->getKey()) : null;

        return [
            'networks' => Outbox::chosen($record),
            'message' => $options?->message,
            'share_at' => $options?->share_at?->format('Y-m-d H:i:s'),
        ];
    }
}
