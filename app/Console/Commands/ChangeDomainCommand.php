<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\ChangeDomain;
use Illuminate\Console\Command;

class ChangeDomainCommand extends Command
{
    protected $signature = 'qalam:change-domain
        {url : The new site address, e.g. https://example.com}
        {--dry-run : Show what would change without changing anything}';

    protected $description = 'Move the site to a new domain: update APP_URL, clear caches and rewrite stored links';

    public function handle(ChangeDomain $changer): int
    {
        app()->setLocale('en');

        $result = $changer->run(
            (string) $this->argument('url'),
            dryRun: (bool) $this->option('dry-run'),
            listener: fn (string $status, string $message) => $this->line($this->format($status, $message)),
        );

        $this->newLine();

        if ($result->ok) {
            $this->components->info($result->summary());

            return self::SUCCESS;
        }

        $this->components->error($result->error ?? 'Failed.');

        return self::FAILURE;
    }

    private function format(string $status, string $message): string
    {
        return match ($status) {
            'done' => '  <fg=green>✔</> '.$message,
            'failed' => '  <fg=red>✘</> '.$message,
            'warning' => '  <fg=yellow>!</> '.$message,
            'skipped' => '  <fg=gray>–</> '.$message,
            'planned' => '  <fg=cyan>›</> '.$message,
            default => '  '.$message,
        };
    }
}
