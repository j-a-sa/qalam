<?php

declare(strict_types=1);

namespace App\Filament\Actions;

use App\Marketplace\MarketReporter;
use App\Plugins\PluginRecord;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;

/** "Report" for one installed plugin or theme: sends a signed report about it to the Marketplace. */
class ReportItemAction
{
    public static function make(string $type, string $permission): Action
    {
        return Action::make('report')
            ->label(fn (array $arguments) => ($arguments['failure'] ?? false) ? __('market.report.action_failure') : __('market.report.action'))
            ->icon('heroicon-o-flag')
            ->color('gray')
            ->size('sm')
            ->visible(fn () => auth()->user()?->can($permission) ?? false)
            ->modalHeading(__('market.report.heading'))
            ->modalDescription(__('market.report.description'))
            ->modalSubmitActionLabel(__('market.report.submit'))
            ->fillForm(fn (array $arguments) => self::prefill($type, (string) ($arguments['slug'] ?? ''), (bool) ($arguments['failure'] ?? false)))
            ->schema(fn (array $arguments) => [
                Select::make('reason')
                    ->label(__('market.report.reason'))
                    ->options(collect(MarketReporter::REASONS)->mapWithKeys(fn (string $r) => [$r => __('market.report.reasons.'.$r)])->all())
                    ->required(),
                Textarea::make('details')
                    ->label(__('market.report.details'))
                    ->helperText(__('market.report.details_help'))
                    ->required()
                    ->minLength(10)
                    ->maxLength(2000)
                    ->rows(5),
                Toggle::make('technical')
                    ->label(__('market.report.technical'))
                    ->helperText(fn () => __('market.report.technical_help', ['info' => self::describe(app(MarketReporter::class)->technical($type, (string) ($arguments['slug'] ?? '')))]))
                    ->default(true),
            ])
            ->action(function (array $data, array $arguments) use ($type, $permission) {
                abort_unless(auth()->user()?->can($permission), 403);

                $error = app(MarketReporter::class)->send($type, (string) ($arguments['slug'] ?? ''), (string) $data['reason'], (string) $data['details'], (bool) ($data['technical'] ?? false));

                $error === null
                    ? Notification::make()->title(__('market.report.sent'))->success()->send()
                    : Notification::make()->title(__('market.report.failed'))->body(__('market.report.errors.'.$error))->danger()->send();
            });
    }

    /** For a plugin Qalam switched off after an error: reason "broken" and the error, ready to send. */
    private static function prefill(string $type, string $slug, bool $failure): array
    {
        $defaults = ['technical' => true];
        $record = $failure && $type === 'plugin' && $slug !== '' ? PluginRecord::query()->where('slug', $slug)->first() : null;

        if (! $record || $record->status !== PluginRecord::FAILED || blank($record->last_error)) {
            return $defaults;
        }

        return $defaults + [
            'reason' => 'broken',
            'details' => mb_substr(__('market.report.failure_details', [
                'when' => $record->failed_at?->toDateTimeString() ?? '-',
                'error' => mb_substr((string) $record->last_error, 0, 1500),
            ]), 0, 2000),
        ];
    }

    private static function describe(array $technical): string
    {
        return collect([
            isset($technical['qalam']) ? 'Qalam '.$technical['qalam'] : null,
            isset($technical['php']) ? 'PHP '.$technical['php'] : null,
            ($technical['errors'] ?? []) !== [] ? __('market.report.last_error') : null,
        ])->filter()->implode(app()->getLocale() === 'ar' ? '، ' : ', ');
    }
}
