<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Core\Audit\Audit;
use App\Models\ActivityLog;
use App\Plugins\PluginManager;
use Filament\Widgets\Widget;
use Illuminate\Support\Carbon;
use Throwable;

/** The last things that happened on the site: sign-ins and edits from the audit log, and backups. */
class RecentActivity extends Widget
{
    protected static ?int $sort = 5;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = ['default' => 'full', 'lg' => 2];

    protected string $view = 'admin.widgets.recent-activity';

    public static function canView(): bool
    {
        return auth()->user()?->hasRole('admin') ?? false;
    }

    /** @return list<array{text: string, at: Carbon, ok: bool}> */
    public function entries(): array
    {
        $entries = [];
        $plugins = app(PluginManager::class);

        try {
            if (Audit::ready()) {
                foreach (ActivityLog::query()->where('action', 'not like', 'cli.%')->where('action', '!=', 'api.request')->latest('id')->limit(5)->get() as $row) {
                    $entries[] = [
                        'text' => trim(($row->user_name ? $row->user_name.' — ' : '').$row->action.($row->subject ? ': '.$row->subject : '')),
                        'at' => Carbon::parse($row->created_at),
                        'ok' => false,
                    ];
                }
            }

            foreach (array_slice(\App\Core\Backup\Backups::all(), 0, 5) as $backup) {
                $entries[] = ['text' => __('dashboard.activity.backup'), 'at' => Carbon::createFromTimestamp((int) $backup['time']), 'ok' => true];
            }
        } catch (Throwable $e) {
            report($e);
        }

        usort($entries, fn (array $a, array $b) => $b['at'] <=> $a['at']);

        return array_slice($entries, 0, 5);
    }
}
