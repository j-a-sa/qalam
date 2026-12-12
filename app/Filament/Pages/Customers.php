<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Core\Business\Currency;
use App\Core\Customers\Directory;
use App\Plugins\Hooks;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/** Sales -> Customers: everyone who ordered, booked, wrote in or subscribed, as one list. */
class Customers extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'customers';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static ?int $navigationSort = 40;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.sales');
    }

    public static function getNavigationLabel(): string
    {
        return __('customers.title');
    }

    public function getTitle(): string
    {
        return __('customers.title');
    }

    public function getSubheading(): ?string
    {
        return __('customers.lead');
    }

    public static function canAccess(): bool
    {
        return (auth()->user()?->can('customers.manage') ?? false) && Hooks::applyFilters('customers.sources', []) !== [];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')->label(__('customers.export'))->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->action(fn () => $this->export()),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(function (?string $search, int $page, int $recordsPerPage, ?string $sortColumn, ?string $sortDirection) {
                $rows = collect(Directory::all())->values();

                if (filled($search)) {
                    $needle = mb_strtolower(trim($search));
                    $digits = Directory::phone($search);
                    $rows = $rows->filter(fn (array $c) => str_contains(mb_strtolower($c['name'].' '.$c['email']), $needle) || ($digits !== '' && str_contains($c['phone'], $digits)));
                }

                $column = in_array($sortColumn, ['name', 'last_at', 'amount'], true) ? $sortColumn : 'last_at';
                $rows = $rows->sortBy($column, SORT_NATURAL | SORT_FLAG_CASE, ($sortDirection ?? 'desc') === 'desc')->values();

                return new LengthAwarePaginator($rows->forPage($page, $recordsPerPage)->keyBy('key')->all(), $rows->count(), $recordsPerPage, $page);
            })
            ->defaultSort('last_at', 'desc')
            ->columns([
                TextColumn::make('name')->label(__('customers.name'))->searchable()->sortable()->weight('bold')->placeholder('-'),
                TextColumn::make('email')->label(__('customers.email'))->copyable()->placeholder('-'),
                TextColumn::make('phone')->label(__('customers.phone'))->copyable()->placeholder('-'),
                TextColumn::make('sources')->label(__('customers.sources'))->badge()
                    ->state(fn (array $record) => collect($record['sources'])->map(fn (int $n, string $s) => $n > 1 ? $s.' x'.$n : $s)->values()->all()),
                TextColumn::make('amount')->label(__('customers.spent'))->sortable()
                    ->formatStateUsing(fn ($state) => (int) $state > 0 ? Currency::format((int) $state) : '-'),
                TextColumn::make('last_at')->label(__('customers.last_seen'))->sortable()->wrap()
                    ->formatStateUsing(fn ($state) => (int) $state > 0 ? qalam_date(Carbon::createFromTimestamp((int) $state)) : '-'),
            ])
            ->emptyStateHeading(__('customers.empty'));
    }

    public function export(): StreamedResponse
    {
        abort_unless(static::canAccess(), 403);

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['name', 'email', 'phone', 'sources', 'spent', 'first_seen', 'last_seen']);

            $timezone = app(\App\Core\Dates\QalamDate::class)->settings()->timezone;
            $day = fn (int $at) => \Illuminate\Support\Carbon::createFromTimestamp($at, $timezone)->format('Y-m-d');

            foreach (Directory::all() as $c) {
                fputcsv($out, \App\Core\Documents\Csv::row([
                    $c['name'], $c['email'], $c['phone'],
                    collect($c['sources'])->map(fn (int $n, string $s) => $s.' ('.$n.')')->implode('; '),
                    number_format($c['amount'] / 100, 2, '.', ''),
                    $c['first_at'] ? $day($c['first_at']) : '', $c['last_at'] ? $day($c['last_at']) : '',
                ]));
            }

            fclose($out);
        }, 'customers-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
