<?php

namespace Tests;

use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationManager;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        config(['qalam.search.path' => storage_path('framework/testing/search-'.(\Illuminate\Support\Facades\ParallelTesting::token() ?: 'main').'/'.bin2hex(random_bytes(6)))]);

        if ($token = \Illuminate\Support\Facades\ParallelTesting::token()) {
            config([
                'qalam.update_progress_file' => storage_path('app/qalam-update-test-'.$token.'.json'),
                'qalam.scheduler_heartbeat_file' => storage_path('app/qalam/scheduler-heartbeat-test-'.$token),
            ]);
        }

        if (Schema::hasTable('roles') && ! DB::table('roles')->exists()) {
            $this->seed(RolesAndPermissionsSeeder::class);
        }
    }

    protected function tearDown(): void
    {
        if ($this->app !== null) {
            $directory = (string) config('qalam.search.path');
            app(\App\Search\TntIndex::class)->drop();
            @rmdir($directory);
        }

        parent::tearDown();
    }

    protected function adminNav(): array
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->app->forgetInstance(NavigationManager::class);
        \App\Filament\Support\AdminHubs::flush();

        return collect(Filament::getNavigation())
            ->mapWithKeys(fn ($group) => [(string) $group->getLabel() => collect($group->getItems())->map(fn ($item) => (string) $item->getLabel())->values()->all()])
            ->all();
    }

    protected function adminNavLabels(): array
    {
        return array_merge(...array_values($this->adminNav()));
    }
}
