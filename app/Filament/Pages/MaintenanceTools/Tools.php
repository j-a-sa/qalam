<?php

declare(strict_types=1);

namespace App\Filament\Pages\MaintenanceTools;

use App\Core\Tools\ToolBusyException;
use App\Core\Tools\ToolRunner;
use App\Core\Transfer\SiteExporter;
use App\Core\Transfer\SiteImporter;
use App\Domain\ChangeDomain;
use App\Filament\Clusters\MaintenanceTools;
use App\Models\ActivityLog;
use App\Models\ToolRun;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * System → Maintenance & Tools → Tools. Every tool runs as a ToolRun processed in chunks by the
 * wire:poll on this page (see ToolRunner), so nothing depends on a queue worker or a cron job.
 */
class Tools extends Page
{
    use WithFileUploads;

    /** Seconds of work per poll; well inside the 30 s max_execution_time common on shared hosting. */
    public const BUDGET = 3.0;

    /** How long a dry run stays valid for "Apply". */
    public const DRY_RUN_TTL_MINUTES = 60;

    protected static ?string $cluster = MaintenanceTools::class;

    protected static ?string $slug = 'tools';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-wrench';

    protected static ?int $navigationSort = 20;

    protected string $view = 'admin.maintenance-tools.tools';

    public string $oldUrl = '';

    public string $newUrl = '';

    public $importFile = null;

    public bool $importUsers = true;

    public bool $importSettings = true;

    /** Runs started or seen running from this page, to notify when they finish. */
    public array $watching = [];

    public static function canAccess(): bool
    {
        return MaintenanceTools::isSuperAdmin();
    }

    public static function getNavigationLabel(): string
    {
        return __('tools.title');
    }

    public function getTitle(): string
    {
        return __('tools.title');
    }

    public function mount(): void
    {
        $this->newUrl = rtrim((string) config('app.url'), '/');
        $this->watching = ToolRun::query()->active()->pluck('id')->all();
    }

    public function runTool(string $tool, ?string $target = null): void
    {
        if (! in_array($tool, ['clear_cache', 'market_catalog', 'sitemap', 'rerender', 'regenerate_images'], true)) {
            return;
        }

        $this->start($tool, $tool === 'clear_cache' ? ['target' => $target ?? 'all'] : []);
    }

    public function dryRunReplace(): void
    {
        $this->start('replace_url', ['old' => $this->oldUrl, 'new' => $this->newUrl, 'dry_run' => true]);
    }

    public function applyReplace(): void
    {
        abort_unless(static::canAccess(), 403);

        try {
            $old = ChangeDomain::normalizeUrl($this->oldUrl);
            $new = ChangeDomain::normalizeUrl($this->newUrl);
        } catch (InvalidArgumentException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }

        if (! $this->matchingDryRun($old, $new)) {
            Notification::make()->title(__('tools.replace.needs_dry_run'))->warning()->send();

            return;
        }

        $this->start('replace_url', ['old' => $old, 'new' => $new, 'dry_run' => false]);
    }

    public function exportSite(): void
    {
        $this->start('site_export', []);
    }

    public function downloadExport(string $name): ?BinaryFileResponse
    {
        abort_unless(static::canAccess(), 403);

        $path = SiteExporter::path($name);

        return $path ? response()->download($path, $name) : null;
    }

    public function importSite(): void
    {
        abort_unless(static::canAccess(), 403);

        if (! $this->importFile) {
            Notification::make()->title(__('transfer.import.needs_file'))->warning()->send();

            return;
        }

        $this->validate(['importFile' => ['file', 'mimes:zip', 'max:'.(int) floor(self::uploadLimit() / 1024)]]);

        File::ensureDirectoryExists(SiteImporter::directory());
        $copy = SiteImporter::directory().'/upload-'.Str::lower(Str::random(12)).'.zip';
        File::copy($this->importFile->getRealPath(), $copy);
        $this->importFile->delete();
        $this->importFile = null;

        $this->start('site_import', ['file' => $copy, 'users' => $this->importUsers, 'settings' => $this->importSettings]);
        File::delete($copy);
    }

    /** The largest file the browser can send here, in bytes: the smallest of Livewire's and PHP's limits. */
    public static function uploadLimit(): int
    {
        $bytes = function (string $value): int {
            $value = trim($value);
            $number = (int) $value;

            return match (strtolower(substr($value, -1))) {
                'g' => $number * 1024 ** 3,
                'm' => $number * 1024 ** 2,
                'k' => $number * 1024,
                default => $number,
            };
        };
        $limits = [12 * 1024 * 1024];

        foreach (['upload_max_filesize', 'post_max_size'] as $key) {
            $value = $bytes((string) ini_get($key));

            if ($value > 0) {
                $limits[] = $value;
            }
        }

        return min($limits);
    }

    /** Called by wire:poll while a run is active: processes the next chunk(s). */
    public function tick(ToolRunner $runner): void
    {
        abort_unless(static::canAccess(), 403);

        $active = $runner->active();
        $budget = self::BUDGET / max(1, $active->count());

        foreach ($active as $run) {
            $this->watching = array_values(array_unique([...$this->watching, $run->id]));
            $runner->advance($run, $budget);
        }

        $this->notifyFinished();
    }

    public function getViewData(): array
    {
        $runner = app(ToolRunner::class);
        $active = $runner->active();
        $dryRun = null;

        try {
            $dryRun = $this->oldUrl !== '' && $this->newUrl !== ''
                ? $this->matchingDryRun(ChangeDomain::normalizeUrl($this->oldUrl), ChangeDomain::normalizeUrl($this->newUrl))
                : null;
        } catch (InvalidArgumentException) {
        }

        return [
            'active' => $active,
            'busy' => $active->pluck('tool')->all(),
            'dryRun' => $dryRun,
            'recent' => ToolRun::query()->with('user')->latest('id')->limit(15)->get(),
            'activity' => ActivityLog::query()->with('user')->latest('id')->limit(10)->get(),
            'areas' => \App\Core\Tools\Tools\ReplaceUrl::COUNTERS,
            'exports' => SiteExporter::exports(),
            'uploadLimit' => self::uploadLimit(),
            'lastImport' => ToolRun::query()->where('tool', 'site_import')->where('status', ToolRun::COMPLETED)->latest('id')->first(),
        ];
    }

    private function start(string $tool, array $params): void
    {
        abort_unless(static::canAccess(), 403);

        try {
            $run = app(ToolRunner::class)->start($tool, $params, auth()->user());
        } catch (InvalidArgumentException|ToolBusyException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }

        $this->watching[] = $run->id;

        // Do the first chunk right away: quick tools finish in this request, longer ones continue on the poll.
        $run = app(ToolRunner::class)->advance($run, self::BUDGET);

        if (! $run->isRunning()) {
            $this->notifyFinished();

            return;
        }

        Notification::make()->title(__('tools.started', ['tool' => __('tools.names.'.$tool)]))->info()->send();
    }

    private function matchingDryRun(string $old, string $new): ?ToolRun
    {
        return ToolRun::query()
            ->where('tool', 'replace_url')
            ->where('status', ToolRun::COMPLETED)
            ->where('finished_at', '>=', now()->subMinutes(self::DRY_RUN_TTL_MINUTES))
            ->latest('id')
            ->limit(20)
            ->get()
            ->first(fn (ToolRun $run) => ($run->params['dry_run'] ?? false) === true
                && ($run->params['old'] ?? null) === $old
                && ($run->params['new'] ?? null) === $new);
    }

    private function notifyFinished(): void
    {
        if ($this->watching === []) {
            return;
        }

        $finished = ToolRun::query()->whereIn('id', $this->watching)->where('status', '!=', ToolRun::RUNNING)->get();

        foreach ($finished as $run) {
            $name = __('tools.names.'.$run->tool);

            if ($run->status === ToolRun::COMPLETED) {
                $title = $run->tool === 'replace_url'
                    ? __(($run->params['dry_run'] ?? false) ? 'tools.replace.dry_result' : 'tools.replace.applied', ['count' => $run->affected])
                    : __('tools.finished', ['tool' => $name, 'count' => $run->affected]);

                Notification::make()->title($title)->success()->send();
            } else {
                Notification::make()->title(__('tools.failed', ['tool' => $name]))->body($run->error)->danger()->persistent()->send();
            }
        }

        $this->watching = array_values(array_diff($this->watching, $finished->pluck('id')->all()));
    }
}
