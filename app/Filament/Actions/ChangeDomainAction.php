<?php

declare(strict_types=1);

namespace App\Filament\Actions;

use App\Demo\DemoGuard;
use App\Domain\ChangeDomain;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;

/**
 * "Change domain" for hosts without SSH. Runs ChangeDomain in-process, exactly like
 * `php artisan qalam:change-domain`.
 */
class ChangeDomainAction
{
    public static function make(): Action
    {
        return Action::make('changeDomain')
            ->label(__('domain.action'))
            ->icon('heroicon-o-globe-alt')
            ->color('gray')
            ->visible(fn () => (auth()->user()?->can('settings.manage') ?? false) && DemoGuard::allowsDomainChange(auth()->user()))
            ->requiresConfirmation()
            ->modalIcon('heroicon-o-globe-alt')
            ->modalHeading(__('domain.heading'))
            // Only the address is isolated as LTR, so the Arabic label and its colon keep RTL order.
            ->modalDescription(fn () => new HtmlString(e(__('domain.description')).'<br><br>'.str_replace(
                '__URL__',
                '<bdi dir="ltr">'.e(rtrim((string) config('app.url'), '/')).'</bdi>',
                e(__('domain.current', ['url' => '__URL__'])),
            )))
            ->modalSubmitActionLabel(__('domain.confirm'))
            ->schema([
                TextInput::make('url')
                    ->label(__('domain.url'))
                    ->helperText(__('domain.url_help'))
                    ->placeholder('https://example.com')
                    ->required()
                    ->maxLength(255)
                    ->extraInputAttributes(['dir' => 'ltr', 'autocomplete' => 'off'])
                    ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) {
                        try {
                            ChangeDomain::normalizeUrl((string) $value);
                        } catch (InvalidArgumentException $e) {
                            $fail($e->getMessage());
                        }
                    }),
            ])
            ->action(function (array $data, Action $action) {
                abort_unless(auth()->user()?->can('settings.manage') && DemoGuard::allowsDomainChange(auth()->user()), 403);

                $result = app(ChangeDomain::class)->run((string) $data['url']);

                $lines = collect($result->steps)
                    ->reject(fn (array $s) => $s['status'] === 'info')
                    ->map(fn (array $s) => e($s['message']))
                    ->implode('<br>');

                if ($result->ok) {
                    Notification::make()
                        ->title($result->summary())
                        ->body($lines)
                        ->success()
                        ->persistent()
                        ->actions([
                            Action::make('open')
                                ->label(__('domain.open_new'))
                                ->url($result->newUrl.'/admin', shouldOpenInNewTab: true),
                        ])
                        ->send();

                    return;
                }

                Notification::make()
                    ->title((string) $result->error)
                    ->body($lines)
                    ->danger()
                    ->persistent()
                    ->send();

                $action->halt();
            });
    }
}
