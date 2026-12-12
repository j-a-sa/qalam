<?php

namespace QalamSmtp;

use App\Filament\Pages\SiteSettings;
use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use QalamSmtp\Filament\SmtpPage;
use QalamSmtp\Models\LogEntry;
use Symfony\Component\Mime\Message;
use Symfony\Component\Mime\RawMessage;
use Throwable;

class Plugin extends BasePlugin
{
    public const HEADER = 'X-Qalam-Log';

    /** @var array<string, int> log ids of messages being sent in this request, by header token */
    private static array $pending = [];

    public function register(): void
    {
        Hooks::filter('admin.hubs', fn (array $hubs) => $hubs + ['mail' => [
            'label' => __('qalam-smtp::messages.hub'),
            'icon' => 'heroicon-o-envelope',
            'group' => __('admin.nav.site'),
            'sort' => 50,
            'items' => [
                ['page' => SmtpPage::class],
                ['url' => SiteSettings::getUrl(['tab' => SiteSettings::MAIL_TAB]), 'label' => __('qalam-smtp::messages.tab_server'), 'visible' => SiteSettings::canAccess()],
                ['plugin' => 'qalam-smtp', 'label' => __('qalam-smtp::messages.tab_log_settings')],
            ],
        ]]);

        Event::listen(MessageSending::class, function (MessageSending $event) {
            if (! $this->setting('log_enabled', true)) {
                return;
            }

            try {
                $to = collect($event->message->getTo())->map(fn ($a) => $a->getAddress())->implode(', ');
                $entry = LogEntry::query()->create([
                    'to' => mb_substr($to, 0, 500),
                    'subject' => mb_substr((string) $event->message->getSubject(), 0, 500),
                    'mailer' => (string) config('mail.default'),
                    'status' => LogEntry::SENDING,
                ]);
                // The header reaches recipients: a random token instead of the sequential log id, which
                // would reveal how much mail the site sends.
                $token = bin2hex(random_bytes(12));
                self::$pending[$token] = $entry->id;
                $event->message->getHeaders()->addTextHeader(self::HEADER, $token);
            } catch (Throwable $e) {
                report($e);
            }
        });

        Event::listen(MessageSent::class, function (MessageSent $event) {
            $token = (string) $event->message->getHeaders()->get(self::HEADER)?->getBodyAsString();
            $id = self::$pending[$token] ?? null;
            unset(self::$pending[$token]);

            if ($id) {
                try {
                    LogEntry::query()->whereKey((int) $id)->update(['status' => LogEntry::SENT]);
                } catch (Throwable $e) {
                    report($e);
                }
            }
        });
    }

    public function boot(): void
    {
        Mail::extend(OAuthTransport::NAME, fn () => OAuthTransport::make());
        OAuth::apply();
    }

    /** Marks a message's log entry as failed with the reason, e.g. an access token that could not be renewed. */
    public static function failed(RawMessage $message, string $error): void
    {
        if (! $message instanceof Message) {
            return;
        }

        $token = (string) $message->getHeaders()->get(self::HEADER)?->getBodyAsString();
        $id = self::$pending[$token] ?? null;
        unset(self::$pending[$token]);

        if ($id) {
            try {
                LogEntry::query()->whereKey((int) $id)->update(['status' => LogEntry::FAILED, 'error' => mb_substr($error, 0, 2000)]);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->call(function () {
            LogEntry::query()->where('created_at', '<', now()->subDays(max(1, (int) $this->setting('keep_days', 30))))->delete();
            LogEntry::query()->where('status', LogEntry::SENDING)->where('created_at', '<', now()->subMinutes(10))->update(['status' => LogEntry::FAILED, 'error' => __('qalam-smtp::messages.unconfirmed')]);
        })->hourly()->name('qalam-smtp:prune')->withoutOverlapping();
    }

    public function adminPages(): array
    {
        return [SmtpPage::class];
    }
}
