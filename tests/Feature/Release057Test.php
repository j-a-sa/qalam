<?php

use App\Plugins\PluginManager;
use App\Plugins\SafeMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\PluginFixture;

beforeEach(function () {
    app(SafeMode::class)->clear();
});

afterEach(function () {
    PluginFixture::cleanup();
    app(SafeMode::class)->clear();
    Schema::dropIfExists('fixture_shared_items');
    Schema::dropIfExists('fixture_own_items');
});

it('keeps a migration another plugin ships when one of them is uninstalled', function () {
    $shared = <<<'PHP'
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void { if (! Schema::hasTable('fixture_shared_items')) { Schema::create('fixture_shared_items', fn (Blueprint $t) => $t->id()); } }
    public function down(): void { Schema::dropIfExists('fixture_shared_items'); }
};
PHP;
    $own = <<<'PHP'
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void { Schema::create('fixture_own_items', fn (Blueprint $t) => $t->id()); }
    public function down(): void { Schema::dropIfExists('fixture_own_items'); }
};
PHP;
    $old = PluginFixture::make('', [], [
        'database/migrations/2026_01_01_000000_create_fixture_shared_items.php' => $shared,
        'database/migrations/2026_01_02_000000_create_fixture_own_items.php' => $own,
    ]);
    $new = PluginFixture::make('', [], ['database/migrations/2026_01_01_000000_create_fixture_shared_items.php' => $shared]);
    $plugins = app(PluginManager::class);
    $plugins->refresh();
    $plugins->activate($old);
    $plugins->activate($new);

    $plugins->uninstall($old);

    expect(Schema::hasTable('fixture_shared_items'))->toBeTrue()
        ->and(DB::table('migrations')->where('migration', '2026_01_01_000000_create_fixture_shared_items')->exists())->toBeTrue()
        ->and(Schema::hasTable('fixture_own_items'))->toBeFalse()
        ->and(DB::table('migrations')->where('migration', '2026_01_02_000000_create_fixture_own_items')->exists())->toBeFalse()
        ->and(is_dir(storage_path('app/qalam/tmp')) ? glob(storage_path('app/qalam/tmp/rollback-*')) : [])->toBe([]);
});

it('swaps new files first, then the autoloader, then changed files', function () {
    $old = ['app/A.php', 'vendor/composer/autoload_static.php', 'app/Providers/AppServiceProvider.php', 'app/Gone.php'];
    $new = ['app/Providers/AppServiceProvider.php', 'vendor/composer/autoload_static.php', 'app/Core/New.php', 'app/A.php'];

    expect(App\Updater\Updater::swapOrder($new, $old))->toBe([
        'app/Core/New.php',
        'vendor/composer/autoload_static.php',
        'app/Providers/AppServiceProvider.php',
        'app/A.php',
    ]);
});
