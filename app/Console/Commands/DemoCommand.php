<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Demo\DemoContent;
use App\Demo\DemoSnapshot;
use App\Kits\DemoKitSwitch;
use App\Kits\SiteKits;
use App\Models\Post;
use App\Themes\ThemeManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;
use Throwable;

class DemoCommand extends Command
{
    protected $signature = 'qalam:demo
        {--reset : Undo visitor changes: restore the demo snapshot if there is one, otherwise delete all content, media, menus and non-admin users and seed again}
        {--rebuild : Delete all content and seed again with the default theme, ignoring any snapshot}
        {--snapshot : Save the current site (database, plugins, themes, uploads) as the state --reset returns to}
        {--kit= : After seeding, turn the site into a site kit from resources/kits (store, clinic…)}
        {--market : Install a kit\'s missing plugins and theme from the market}
        {--switch-kit : Public demo: if a visitor asked for a site kit, reset to the snapshot and apply it}
        {--force : Run without confirmation}';

    protected $description = 'Fill the site with Arabic and English demo content, or reset the public demo';

    public function handle(DemoContent $demo, DemoSnapshot $snapshot, ThemeManager $themes): int
    {
        $reset = (bool) $this->option('reset');
        $rebuild = (bool) $this->option('rebuild');
        $destructive = $reset || $rebuild || $this->option('snapshot');

        if ($destructive && ! config('qalam.demo.enabled') && ! $this->option('force')) {
            $this->components->error('Reset deletes every post, page, media file, menu and non-admin user. Set QALAM_DEMO=true or pass --force.');

            return self::FAILURE;
        }

        if ($this->option('switch-kit')) {
            return $this->switchKit($snapshot);
        }

        if (filled($this->option('kit')) && ! $reset && ! $rebuild) {
            return $this->applyKit();
        }

        if ($this->option('snapshot')) {
            $snapshot->take();
            $this->components->info('Demo snapshot saved. Every --reset now returns the site to this state.');

            return self::SUCCESS;
        }

        if ($reset && ! $rebuild && config('qalam.demo.enabled') && $snapshot->exists()) {
            // Some shared hosts send SIGHUP to cron jobs mid-way; a half-restored demo is worse than a late one.
            if (function_exists('pcntl_signal') && defined('SIGHUP')) {
                pcntl_signal(SIGHUP, SIG_IGN);
            }

            try {
                $snapshot->restore();
            } catch (Throwable $e) {
                report($e);
                $this->components->error('Restoring the demo snapshot failed: '.$e->getMessage());

                return self::FAILURE;
            }

            app(DemoKitSwitch::class)->switched(null);
            $this->components->info('Demo restored from its snapshot.');

            return self::SUCCESS;
        }

        if (! $reset && ! $rebuild && Post::query()->exists() && ! $this->option('force') && ! $this->confirm('The site already has content. Add demo content anyway?')) {
            return self::FAILURE;
        }

        if ($reset || $rebuild) {
            $demo->wipe();

            try {
                $themes->activate(ThemeManager::DEFAULT);
            } catch (Throwable $e) {
                report($e);
            }
        }

        $summary = $demo->seed();

        $this->components->info('Demo content ready.');
        $this->table(['Item', 'Count'], collect($summary)->map(fn ($value, $key) => [$key, $value ?? '—'])->values()->all());

        return filled($this->option('kit')) ? $this->applyKit() : self::SUCCESS;
    }

    private function applyKit(): int
    {
        try {
            $kit = app(SiteKits::class)->apply((string) $this->option('kit'), (bool) $this->option('market'));
        } catch (Throwable $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info('Site kit applied: '.$this->option('kit').' ('.$kit['theme'].').');
        $this->table(['Plugin', 'Examples added'], collect($kit['samples'])->map(fn ($count, $plugin) => [$plugin, $count])->values()->all());

        foreach ($kit['skipped'] as $plugin => $reason) {
            $this->components->warn("Skipped {$plugin}: {$reason}");
        }

        return self::SUCCESS;
    }

    /** The kit is applied by a new PHP process, so it starts from the restored plugins and database rather than this process's copy. */
    private function switchKit(DemoSnapshot $snapshot): int
    {
        $switch = app(DemoKitSwitch::class);

        if (! config('qalam.demo.enabled') || ! ($slug = $switch->take())) {
            return self::SUCCESS;
        }

        if (! app(SiteKits::class)->find($slug)) {
            return self::FAILURE;
        }

        if (function_exists('pcntl_signal') && defined('SIGHUP')) {
            pcntl_signal(SIGHUP, SIG_IGN);
        }

        try {
            if ($snapshot->exists()) {
                $snapshot->restore();
            }
        } catch (Throwable $e) {
            report($e);
            $this->components->error('Restoring the demo snapshot failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $result = Process::path(base_path())->timeout(600)->run([PHP_BINARY, 'artisan', 'qalam:demo', '--kit='.$slug, '--force', '--no-ansi']);
        $this->output->write($result->output());

        if (! $result->successful()) {
            $switch->switched(null);
            $this->components->error('Applying the site kit failed: '.trim($result->errorOutput()));

            return self::FAILURE;
        }

        $switch->switched($slug);

        return self::SUCCESS;
    }
}
