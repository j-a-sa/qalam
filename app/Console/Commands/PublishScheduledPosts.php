<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Content\ScheduledPublisher;
use App\Installer\Installer;
use Illuminate\Console\Command;

class PublishScheduledPosts extends Command
{
    protected $signature = 'qalam:publish-scheduled';

    protected $description = 'Publish scheduled posts whose time has come';

    public function handle(): int
    {
        if (! Installer::isInstalled()) {
            return self::SUCCESS;
        }

        $this->line((string) app(ScheduledPublisher::class)->publishDue());

        return self::SUCCESS;
    }
}
