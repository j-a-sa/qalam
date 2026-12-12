<?php

namespace QalamSeo\Filament\Resources\Redirects\Pages;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use QalamSeo\Filament\Resources\Redirects\RedirectResource;
use QalamSeo\RedirectCsv;

class ListRedirects extends ListRecords
{
    protected static string $resource = RedirectResource::class;

    protected function getHeaderActions(): array
    {
        $t = fn (string $key) => __('qalam-seo::messages.'.$key);

        return [
            Action::make('import')->label($t('import_csv'))->icon('heroicon-o-arrow-up-tray')->color('gray')
                ->modalDescription($t('import_csv_help'))
                ->schema([
                    FileUpload::make('file')->label($t('csv_file'))->required()->storeFiles(false)->maxSize(2048)
                        ->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel', 'application/csv']),
                    Toggle::make('overwrite')->label($t('import_overwrite')),
                ])
                ->action(function (array $data) use ($t) {
                    abort_unless(RedirectResource::canViewAny(), 403);
                    $file = $data['file'];
                    $contents = is_object($file) && method_exists($file, 'get') ? (string) $file->get() : '';
                    $result = RedirectCsv::import($contents, (bool) ($data['overwrite'] ?? false));
                    Notification::make()->title(__('qalam-seo::messages.imported', $result))->success()->send();
                }),
            Action::make('export')->label($t('export_csv'))->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->action(fn () => response()->streamDownload(fn () => print(RedirectCsv::export()), 'redirects-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8'])),
            CreateAction::make(),
        ];
    }
}
