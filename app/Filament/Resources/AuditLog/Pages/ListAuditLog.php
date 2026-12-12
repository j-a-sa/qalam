<?php

declare(strict_types=1);

namespace App\Filament\Resources\AuditLog\Pages;

use App\Filament\Resources\AuditLog\AuditLogResource;
use App\Models\ActivityLog;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListAuditLog extends ListRecords
{
    protected static string $resource = AuditLogResource::class;

    private const EXPORT_LIMIT = 50000;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label(__('security.audit.export'))
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->action(fn () => $this->export()),
        ];
    }

    public function export(): StreamedResponse
    {
        abort_unless(AuditLogResource::canViewAny(), 403);

        $query = $this->getFilteredSortedTableQuery()->reorder('id', 'desc')->limit(self::EXPORT_LIMIT);
        $t = fn (string $key) => __('security.audit.'.$key);

        return response()->streamDownload(function () use ($query, $t) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [$t('when'), $t('user'), $t('action'), $t('source'), $t('subject'), $t('ip'), $t('agent'), $t('details'), $t('changes')]);

            foreach ($query->lazyById(500, 'id') as $entry) {
                /** @var ActivityLog $entry */
                fputcsv($out, array_map(fn ($value) => self::cell($value), [
                    $entry->created_at?->toIso8601String(),
                    $entry->user_name,
                    $entry->action,
                    $entry->source,
                    $entry->subject,
                    $entry->ip,
                    $entry->user_agent,
                    $entry->properties ? json_encode($entry->properties, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '',
                    $entry->changes ? json_encode($entry->changes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '',
                ]));
            }

            fclose($out);
        }, 'audit-log-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Stops spreadsheet apps from running a cell as a formula. */
    private static function cell(mixed $value): string
    {
        $value = (string) $value;

        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }
}
