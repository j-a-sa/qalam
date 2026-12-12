<?php

declare(strict_types=1);

namespace App\Console\Commands\Qalam;

use App\Installer\Installer;
use App\Updater\AutoSecurityUpdate;
use App\Updater\UpdateNotice;
use App\Updater\UpdateService;
use RuntimeException;

class UpdateCheckCommand extends QalamCommand
{
    use DescribesUpdateErrors;

    protected $signature = 'qalam:update:check';

    protected $description = 'Check the Qalam Market for a newer Qalam release';

    protected function perform(): int
    {
        if (! Installer::isInstalled()) {
            return $this->failure($this->t('common.not_installed'));
        }

        $result = app(UpdateService::class)->check();
        app(UpdateNotice::class)->sendEmail();
        $auto = app(AutoSecurityUpdate::class)->run();
        $data = $result + ['current' => (string) config('qalam.version'), 'auto_security_update' => $auto];

        if (isset($result['error'])) {
            throw new RuntimeException($this->updateError((string) $result['error']));
        }

        if (isset($result['version'])) {
            return $this->success($this->t('update.available', ['version' => $result['version'], 'current' => config('qalam.version')]), $data);
        }

        return $this->success($this->t('update.up_to_date', ['current' => config('qalam.version')]), $data);
    }
}
