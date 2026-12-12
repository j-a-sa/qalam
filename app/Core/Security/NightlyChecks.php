<?php

declare(strict_types=1);

namespace App\Core\Security;

use App\Core\Media\UploadsFolder;
use App\Filament\Pages\Security\CoreFiles;
use App\Models\ActivityLog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Throwable;

/** The nightly security work: audit log retention, the uploads folder rules and the core file check. */
final class NightlyChecks
{
    private const LAST_ALERT = 'qalam.integrity.alerted';

    public static function run(): void
    {
        self::pruneAudit();
        UploadsFolder::protect();

        if (SecurityConfig::get('integrity')) {
            self::integrity();
        }
    }

    public static function pruneAudit(): int
    {
        $days = (int) SecurityConfig::get('audit_days');

        if ($days <= 0 || ! Schema::hasTable('activity_log')) {
            return 0;
        }

        $deleted = 0;

        do {
            $batch = ActivityLog::query()->where('created_at', '<', now()->subDays($days))->limit(1000)->delete();
            $deleted += $batch;
        } while ($batch === 1000);

        return $deleted;
    }

    public static function integrity(): void
    {
        $result = FileIntegrity::check();
        $problems = FileIntegrity::problems($result);
        $fingerprint = $problems > 0 ? hash('sha256', json_encode([$result['changed'], $result['missing'], $result['unknown'], $result['suspicious'], $result['signature']])) : null;

        if ($fingerprint === Cache::get(self::LAST_ALERT)) {
            return;
        }

        Cache::forever(self::LAST_ALERT, $fingerprint);

        if ($fingerprint === null || ($to = SecurityConfig::recipients()) === []) {
            return;
        }

        try {
            Mail::raw(__('security.integrity.mail', [
                'site' => url('/'),
                'version' => (string) ($result['version'] ?? config('qalam.version')),
                'changed' => $result['counts']['changed'],
                'missing' => $result['counts']['missing'],
                'unknown' => $result['counts']['unknown'],
                'suspicious' => $result['counts']['suspicious'],
                'url' => CoreFiles::getUrl(panel: 'admin'),
            ]), fn ($message) => $message->to($to)->subject(__('security.integrity.mail_subject', ['site' => (string) config('app.name')])));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
