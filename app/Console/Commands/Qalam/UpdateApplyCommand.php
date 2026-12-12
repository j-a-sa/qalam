<?php

declare(strict_types=1);

namespace App\Console\Commands\Qalam;

use App\Core\System\ServerCapabilities;
use App\Installer\Installer;
use App\Updater\UpdateHistory;
use App\Updater\UpdateService;
use Illuminate\Support\Facades\Process;
use RuntimeException;

class UpdateApplyCommand extends QalamCommand
{
    use DescribesUpdateErrors;

    protected $signature = 'qalam:update:apply {--finish : Only finish an update that was already downloaded} {--force : Do not ask for confirmation}';

    protected $description = 'Download and install the newest Qalam release';

    protected function perform(): int
    {
        if (! Installer::isInstalled()) {
            return $this->failure($this->t('common.not_installed'));
        }

        $updates = app(UpdateService::class);

        if ($this->option('finish')) {
            return $this->finish($updates);
        }

        $available = $updates->available();

        if (! UpdateService::hasPendingUpdate() && ! isset($available['version'])) {
            return $this->success($this->t('update.up_to_date', ['current' => config('qalam.version')]), ['current' => config('qalam.version')]);
        }

        if (! UpdateService::hasPendingUpdate()) {
            if (! $this->confirmed($this->t('update.confirm', ['from' => config('qalam.version'), 'to' => $available['version']]))) {
                return $this->failure($this->t('common.cancelled'));
            }

            try {
                $updates->run();
            } catch (RuntimeException $e) {
                throw new RuntimeException($this->updateError($e->getMessage()));
            }
        }

        if (! ServerCapabilities::procOpenAvailable()) {
            return $this->success($this->t('update.staged'), ['staged' => true]);
        }

        $process = Process::path(base_path())->timeout(900)->run([PHP_BINARY, 'artisan', 'qalam:update:apply', '--finish', '--json', '--lang='.$this->language()]);
        $result = json_decode($process->output(), true);

        if (! is_array($result) || ! ($result['ok'] ?? false)) {
            return $this->failure((string) ($result['message'] ?? $this->t('update.finish_failed')), ['output' => is_array($result) ? $result : trim($process->output().$process->errorOutput())]);
        }

        return $this->success((string) $result['message'], (array) ($result['data'] ?? []));
    }

    private function finish(UpdateService $updates): int
    {
        try {
            $history = $updates->finish();
        } catch (RuntimeException $e) {
            throw new RuntimeException($this->updateError($e->getMessage()));
        }

        if ($history === null) {
            return $this->success($this->t('update.nothing_pending'), ['current' => config('qalam.version')]);
        }

        if ($history->status !== UpdateHistory::SUCCEEDED) {
            return $this->failure($this->t('update.failed', ['status' => $history->status]), ['status' => $history->status, 'version' => $history->to_version]);
        }

        return $this->success($this->t('update.done', ['version' => $history->to_version]), ['status' => $history->status, 'version' => $history->to_version]);
    }
}
