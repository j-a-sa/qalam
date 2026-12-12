<?php

// A UTF-8 BOM before "<?php" is sent as output on every request, and re-saving a file in a legacy
// code page turns Arabic into mojibake. Both slipped past the feature tests once; keep them out.

it('has no UTF-8 BOM in core PHP files', function () {
    $withBom = [];

    foreach (['app', 'bootstrap', 'config', 'database', 'lang', 'routes'] as $dir) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($dir), FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if ($file->getExtension() === 'php' && ! str_contains($file->getPathname(), 'bootstrap'.DIRECTORY_SEPARATOR.'cache')
                && file_get_contents($file->getPathname(), false, null, 0, 3) === "\xEF\xBB\xBF") {
                $withBom[] = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname());
            }
        }
    }

    expect($withBom)->toBe([]);
});

it('keeps the Arabic locale name readable', function () {
    expect(config('qalam.locales.ar.name'))->toBe('العربية');
});
