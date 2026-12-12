<?php

use App\Models\Post;
use App\Plugins\PackageInstaller;
use App\Plugins\PluginManager;
use Illuminate\Support\Facades\File;
use Tests\Support\PluginFixture;

afterEach(function () {
    PluginFixture::cleanup();
});

it('answers HEAD requests for pages like GET', function () {
    Post::factory()->page()->published()->create(['title' => 'من نحن', 'slug' => 'about']);

    $this->get('/about')->assertOk();
    $this->call('HEAD', '/about')->assertOk();
});

it('installs a plugin zip whose plugin.json sits at the zip root', function () {
    $slug = PluginFixture::make();
    $source = base_path('plugins/'.$slug);
    $zipPath = sys_get_temp_dir().'/qalam-root-'.uniqid().'.zip';
    $zip = new ZipArchive;
    $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

    foreach (File::allFiles($source) as $file) {
        $zip->addFile($file->getPathname(), str_replace('\\', '/', $file->getRelativePathname()));
    }

    $zip->close();
    File::deleteDirectory($source);

    app(PackageInstaller::class)->install($zipPath, 'plugin');
    app(PluginManager::class)->refresh();

    expect(is_file(base_path('plugins/'.$slug.'/plugin.json')))->toBeTrue();

    @unlink($zipPath);
});
