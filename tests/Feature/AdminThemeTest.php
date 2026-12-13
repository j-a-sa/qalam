<?php

it('serves the compiled admin theme from a folder the root .htaccess does not block', function () {
    $htaccess = (string) file_get_contents(base_path('.htaccess'));
    preg_match_all('/^\s*RewriteRule\s+(\S+)\s+-\s+\[F/m', $htaccess, $rules);
    $blocked = fn (string $path) => collect($rules[1])->contains(fn (string $rule) => preg_match('#'.$rule.'#i', $path) === 1);

    expect($rules[1])->not->toBeEmpty()
        ->and($blocked('build/assets/theme.css'))->toBeTrue()
        ->and($blocked('qalam-admin/assets/theme.css'))->toBeFalse()
        ->and($blocked('qalam-admin/manifest.json'))->toBeFalse()
        ->and(file_get_contents(base_path('vite.config.js')))->toContain("buildDirectory: 'qalam-admin'")
        ->and(file_get_contents(base_path('build/build.php')))->toContain('public/qalam-admin/manifest.json')
        ->and(file_get_contents(app_path('Providers/Filament/AdminPanelProvider.php')))->toContain("'qalam-admin')");
});

it('uses the admin theme only once it is built or the Vite dev server runs', function () {
    $original = public_path();
    $dir = storage_path('framework/testing/admin-theme-'.uniqid());
    mkdir($dir.'/qalam-admin', 0777, true);
    app()->usePublicPath($dir);

    try {
        $before = \App\Providers\Filament\AdminPanelProvider::adminThemeBuilt();
        file_put_contents($dir.'/hot', 'http://localhost:5173');
        $hot = \App\Providers\Filament\AdminPanelProvider::adminThemeBuilt();
        unlink($dir.'/hot');
        file_put_contents($dir.'/qalam-admin/manifest.json', '{}');
        $built = \App\Providers\Filament\AdminPanelProvider::adminThemeBuilt();
    } finally {
        app()->usePublicPath($original);
        \Illuminate\Support\Facades\File::deleteDirectory($dir);
    }

    expect($before)->toBeFalse()
        ->and($hot)->toBeTrue()
        ->and($built)->toBeTrue();
});
