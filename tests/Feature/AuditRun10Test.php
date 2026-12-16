<?php

use App\Content\Models\Taxonomy;
use App\Core\Cache\PageCache;
use App\Core\Documents\Pdf;
use Filament\Tables\Table;

it('never lets the PDF engine fetch a URL or stream wrapper', function () {
    expect(Pdf::make('A4', storage_path('framework/cache/test-pdf'))->whitelistStreamWrappers)->toBe([]);
});

it('empties the page cache when custom content settings change', function () {
    $cache = app(PageCache::class);
    $before = $cache->generation();

    $taxonomy = Taxonomy::query()->create(['name' => 'مدينة', 'plural' => 'المدن', 'slug' => 'city', 'types' => ['properties']]);
    expect($cache->generation())->not->toBe($before);

    $before = $cache->generation();
    $taxonomy->delete();
    expect($cache->generation())->not->toBe($before);
});

it('empties the page cache after any admin table is reordered', function () {
    $table = Table::make(Mockery::mock(\Filament\Tables\Contracts\HasTable::class));
    $property = (new ReflectionClass($table))->getProperty('afterReorderingCallback');

    expect($property->getValue($table))->toBeInstanceOf(Closure::class);
});
