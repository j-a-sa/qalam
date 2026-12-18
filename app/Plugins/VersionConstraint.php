<?php

declare(strict_types=1);

namespace App\Plugins;

/**
 * Version constraints of plugin/theme manifests and marketplace entries ("requires" php / qalam).
 *
 * Parts separated by commas or spaces must all match; "||" separates alternatives. Supported: >=, <=, >, <, =, ==, !=, a bare version
 * (treated as >=), * (anything), ^ (Composer's caret: same major version, or below 1.0 the same minor, ^0.4
 * means >=0.4 <0.5) and ~ (Composer's tilde: ~1.2 means >=1.2 <2.0, ~1.2.3 means >=1.2.3 <1.3.0, ~1 means >=1 <2).
 * A space after the operator is allowed (">= 1.2"). A pre-release (1.0.0-rc.1) counts as its release, except against a
 * constraint that names a pre-release itself: ">=1.0.0-rc.4" refuses 1.0.0-rc.3 and accepts 1.0.0-rc.4 and 1.0.0.
 */
final class VersionConstraint
{
    public static function satisfies(string $version, string $constraint): bool
    {
        $exact = self::prerelease(trim($version));
        $version = self::full(preg_replace('/^v?(\d+(?:\.\d+){0,2}).*$/', '$1', trim($version)) ?? $version);
        $constraint = preg_replace('/(>=|<=|==|!=|>|<|=|\^|~)\s+/', '$1', $constraint) ?? $constraint;

        // "a || b": either alternative may match.
        foreach (preg_split('/\s*\|\|?\s*/', trim($constraint)) ?: [''] as $alternative) {
            if (self::satisfiesAll($version, $alternative, $exact)) {
                return true;
            }
        }

        return false;
    }

    private static function satisfiesAll(string $version, string $constraint, ?string $exact = null): bool
    {
        foreach (preg_split('/\s*,\s*|\s+/', trim($constraint)) ?: [] as $part) {
            if ($part === '' || $part === '*') {
                continue;
            }

            if (! preg_match('/^(>=|<=|>|<|==|=|!=|\^|~)?\s*v?(\d+(?:\.\d+){0,2})(-[0-9A-Za-z.]+)?/', $part, $m)) {
                return false;
            }

            $operator = $m[1] ?: '>=';
            $target = $m[2];
            $full = self::full($target);

            if (($m[3] ?? '') !== '' && in_array($operator, ['>=', '>', '<=', '<', '=', '==', '!='], true)) {
                if (! version_compare($exact ?? $version, $full.$m[3], $operator === '=' ? '==' : $operator)) {
                    return false;
                }

                continue;
            }

            $ok = match ($operator) {
                '^' => version_compare($version, $full, '>=') && version_compare($version, self::nextMajor($target), '<'),
                '~' => version_compare($version, $full, '>=') && version_compare($version, self::tildeUpperBound($target), '<'),
                '=', '==' => version_compare($version, $full, '=='),
                default => version_compare($version, $full, $operator),
            };

            if (! $ok) {
                return false;
            }
        }

        return true;
    }

    /** The first version a tilde constraint excludes: the last given segment is allowed to grow. */
    public static function tildeUpperBound(string $target): string
    {
        $parts = array_map('intval', explode('.', $target));

        if (count($parts) === 1) {
            return ($parts[0] + 1).'.0.0';
        }

        // ~1.2 -> 2.0.0, ~1.2.3 -> 1.3.0: bump the second-to-last segment and drop the rest.
        array_pop($parts);
        $parts[count($parts) - 1]++;

        return implode('.', array_pad($parts, 3, 0));
    }

    /** The version with its pre-release kept ("1.0.0-rc.4"), or null for a plain release. */
    private static function prerelease(string $version): ?string
    {
        return preg_match('/^v?(\d+(?:\.\d+){0,2})(-[0-9A-Za-z.]+)$/', $version, $m) ? self::full($m[1]).$m[2] : null;
    }

    /** "1.2" and "1.2.0" are the same version: version_compare() alone would rank 1.2.0 above 1.2. */
    private static function full(string $version): string
    {
        return preg_match('/^\d+(\.\d+){0,2}$/', $version) ? implode('.', array_pad(explode('.', $version), 3, '0')) : $version;
    }

    private static function nextMajor(string $target): string
    {
        $parts = array_map('intval', explode('.', $target));

        if ($parts[0] > 0 || count($parts) === 1) {
            return ($parts[0] + 1).'.0.0';
        }

        if (($parts[1] ?? 0) > 0 || count($parts) === 2) {
            return '0.'.(($parts[1] ?? 0) + 1).'.0';
        }

        return '0.0.'.(($parts[2] ?? 0) + 1);
    }
}
