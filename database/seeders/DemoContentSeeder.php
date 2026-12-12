<?php

namespace Database\Seeders;

use App\Demo\DemoContent;
use Illuminate\Database\Seeder;

class DemoContentSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RolesAndPermissionsSeeder::class);

        $summary = app(DemoContent::class)->seed();

        $this->command?->info(json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
