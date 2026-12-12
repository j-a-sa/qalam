<?php

use App\Plugins\HookRegistry;
use App\Plugins\Hooks;
use App\Plugins\SafeMode;

beforeEach(fn () => app(HookRegistry::class)->clear());

it('runs actions in priority order, then registration order', function () {
    $log = [];

    Hooks::action('demo', function () use (&$log) {
        $log[] = 'b';
    }, 20);
    Hooks::action('demo', function () use (&$log) {
        $log[] = 'a';
    }, 5);
    Hooks::action('demo', function () use (&$log) {
        $log[] = 'c';
    }, 20);

    Hooks::doAction('demo');

    expect($log)->toBe(['a', 'b', 'c']);
});

it('passes values through filters with extra arguments', function () {
    Hooks::filter('title', fn (string $v, string $suffix) => $v.$suffix, 10);
    Hooks::filter('title', fn (string $v) => mb_strtoupper($v), 5);

    expect(Hooks::applyFilters('title', 'qalam', '!'))->toBe('QALAM!')
        ->and(Hooks::applyFilters('unknown', 'same'))->toBe('same')
        ->and(Hooks::hasFilter('title'))->toBeTrue()
        ->and(Hooks::hasAction('title'))->toBeFalse();
});

it('isolates failing plugin callbacks and removes the plugin hooks', function () {
    config(['qalam.hook_failure_threshold' => 1]);
    $registry = app(HookRegistry::class);
    app(SafeMode::class)->clear();

    $registry->withOwner('broken', fn () => Hooks::filter('content', fn () => throw new RuntimeException('boom')));
    $registry->withOwner('broken', fn () => Hooks::action('ping', fn () => null));
    Hooks::filter('content', fn (string $v) => $v.'+core');

    expect(Hooks::applyFilters('content', 'x'))->toBe('x+core')
        ->and(Hooks::hasAction('ping'))->toBeFalse()
        ->and(app(SafeMode::class)->pending())->not->toHaveKey('broken')
        ->and(app(SafeMode::class)->hookErrors())->toHaveKey('broken');

    app(SafeMode::class)->clear();
    app(SafeMode::class)->clearHookErrors();
});

it('only reports a single plugin hook failure under the default threshold', function () {
    $registry = app(HookRegistry::class);
    app(SafeMode::class)->clear();

    $registry->withOwner('flaky', fn () => Hooks::filter('content', fn () => throw new RuntimeException('once')));

    expect(Hooks::applyFilters('content', 'x'))->toBe('x')
        ->and(app(SafeMode::class)->pending())->not->toHaveKey('flaky');
});

it('lets core callbacks throw normally', function () {
    Hooks::action('core', fn () => throw new RuntimeException('core failure'));

    expect(fn () => Hooks::doAction('core'))->toThrow(RuntimeException::class, 'core failure');
});

it('ignores a plugin filter returning the wrong type and puts the plugin into safe mode', function () {
    $registry = app(HookRegistry::class);
    app(SafeMode::class)->clear();

    $registry->withOwner('sloppy', fn () => Hooks::filter('typed', fn () => 'not an array'));
    $registry->withOwner('sloppy', fn () => Hooks::action('ping', fn () => null));
    Hooks::filter('typed', fn (array $v) => [...$v, 'core']);

    expect(Hooks::applyTypedFilters('array', 'typed', ['start']))->toBe(['start', 'core'])
        ->and(Hooks::hasAction('ping'))->toBeFalse()
        ->and(app(SafeMode::class)->pending())->toHaveKey('sloppy');

    app(SafeMode::class)->clear();
});

it('checks scalar, nullable, union and class types', function () {
    expect(HookRegistry::matchesType(null, 'string|null'))->toBeTrue()
        ->and(HookRegistry::matchesType('x', 'string|null'))->toBeTrue()
        ->and(HookRegistry::matchesType(1, 'string|null'))->toBeFalse()
        ->and(HookRegistry::matchesType(new ArrayObject, 'Countable'))->toBeTrue()
        ->and(HookRegistry::matchesType(new ArrayObject, '\Countable'))->toBeTrue()
        ->and(HookRegistry::matchesType([], 'Countable'))->toBeFalse()
        ->and(HookRegistry::matchesType(true, 'bool'))->toBeTrue();
});

it('keeps the value when a core filter returns the wrong type', function () {
    Hooks::filter('typed-core', fn () => 42);

    expect(Hooks::applyTypedFilters('string', 'typed-core', 'kept'))->toBe('kept');
});
