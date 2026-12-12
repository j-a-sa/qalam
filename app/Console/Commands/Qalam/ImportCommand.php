<?php

declare(strict_types=1);

namespace App\Console\Commands\Qalam;

use App\Core\Tools\ToolRunner;
use App\Core\Transfer\SiteImporter;
use App\Models\ToolRun;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

class ImportCommand extends QalamCommand
{
    protected $signature = 'qalam:import {file : The export ZIP}
        {--no-users : Do not create users that are not on this site}
        {--no-settings : Keep this site\'s settings}
        {--user= : Email of the author for content whose author is not imported}';

    protected $description = 'Import a ZIP made by qalam:export (or Tools > Export) into this site, keeping what already exists';

    protected function perform(): int
    {
        $source = (string) $this->argument('file');

        if (! is_file($source)) {
            throw new RuntimeException($this->t('import.missing', ['file' => $source]));
        }

        $author = null;

        if ($email = (string) ($this->option('user') ?? '')) {
            $author = User::query()->where('email', $email)->first() ?? throw new RuntimeException($this->t('import.no_user', ['email' => $email]));
        }

        File::ensureDirectoryExists(SiteImporter::directory());
        $copy = SiteImporter::directory().'/upload-'.Str::lower(Str::random(12)).'.zip';
        File::copy($source, $copy);

        $runner = app(ToolRunner::class);

        try {
            $run = $runner->runToCompletion($runner->start('site_import', [
                'file' => $copy,
                'users' => ! $this->option('no-users'),
                'settings' => ! $this->option('no-settings'),
            ], $author));
        } finally {
            File::delete($copy);
        }

        if ($run->status !== ToolRun::COMPLETED) {
            throw new RuntimeException((string) ($run->error ?: $this->t('import.failed')));
        }

        $counts = (array) ($run->result['counts'] ?? []);

        if (! $this->json()) {
            $this->table([$this->t('import.collection'), $this->t('import.created'), $this->t('import.existing')], array_map(
                fn (string $name, array $c) => [$name, $c['created'] ?? 0, $c['existing'] ?? 0],
                array_keys($counts),
                $counts,
            ));
        }

        return $this->success($this->t('import.done', ['count' => $run->affected]), (array) $run->result);
    }
}
