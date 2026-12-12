<?php

use App\Core\Media\ImageProcessor;

beforeEach(fn () => $this->limit = ini_get('memory_limit'));

afterEach(fn () => ini_set('memory_limit', $this->limit));

it('refuses images whose decoding would need more than the memory ceiling', function () {
    $processor = new ImageProcessor;

    // 20000 x 20000 pixels: a classic decompression bomb (a few KB as PNG, gigabytes once decoded).
    expect($processor->hasMemoryFor(20000, 20000))->toBeFalse();

    // Even with an unlimited memory_limit.
    ini_set('memory_limit', '-1');
    expect($processor->hasMemoryFor(20000, 20000))->toBeFalse()
        ->and($processor->hasMemoryFor(0, 100))->toBeFalse();
});

it('raises memory_limit for a large photo, but never above the ceiling', function () {
    $processor = new ImageProcessor;
    // Start just above what the process already uses (the full suite uses more than 128M by now).
    $start = (int) ceil((memory_get_usage(true) + 8 * 1024 * 1024) / 1048576) * 1048576;
    ini_set('memory_limit', (string) $start);

    expect($processor->hasMemoryFor(6000, 4000))->toBeTrue();

    $raised = (int) ini_get('memory_limit');

    expect($raised)->toBeGreaterThan($start)
        ->and($raised)->toBeLessThanOrEqual(ImageProcessor::MEMORY_CEILING);
});

it('processes ordinary images without touching memory_limit', function () {
    ini_set('memory_limit', '256M');

    expect((new ImageProcessor)->hasMemoryFor(1200, 800))->toBeTrue()
        ->and(ini_get('memory_limit'))->toBe('256M');
});
