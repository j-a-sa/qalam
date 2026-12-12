<?php

namespace QalamSecurity;

use App\Core\Settings\Settings;
use App\Core\Security\SecurityConfig;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Plugin and theme file check. Records a fingerprint (SHA-256) of every PHP and server-config file in
 * the installed plugins and themes, then compares each day: a changed, added or removed file is
 * reported. A plugin or theme is re-recorded quietly when its version changes (an update). Qalam's own
 * files and the upload folders are checked by Qalam against the release checksums.
 */
final class Integrity
{
    public const STATE = 'security.integrity';

    public const LIST_LIMIT = 100;

    private const EXTENSIONS = ['php', 'phtml', 'phar', 'php5', 'php7', 'pht', 'htaccess', 'ini'];

    private const SKIP = ['vendor', 'node_modules', 'storage', 'bootstrap/cache', 'public/uploads', 'build', 'tests', '.git'];

    /** The folder checked: the Qalam installation (tests point it at a scratch copy). */
    public static ?string $root = null;

    public static function root(): string
    {
        return rtrim(str_replace('\\', '/', self::$root ?? base_path()), '/');
    }

    public static function baselinePath(): string
    {
        return self::root().'/storage/app/qalam-security/integrity.json';
    }

    /** @return array{changed: list<string>, added: list<string>, removed: list<string>, checked_at: string, baseline: int} */
    public static function check(bool $notify = true): array
    {
        $current = self::scan();
        $versions = self::versions();
        $baseline = self::baseline();
        if ($baseline === null) {
            $baseline = ['versions' => $versions, 'files' => $current];
        }

        foreach ($versions as $group => $version) {
            if (($baseline['versions'][$group] ?? null) !== $version) {
                $baseline['files'] = array_merge(
                    array_filter($baseline['files'], fn (string $path) => self::group($path) !== $group, ARRAY_FILTER_USE_KEY),
                    array_filter($current, fn (string $path) => self::group($path) === $group, ARRAY_FILTER_USE_KEY),
                );
                $baseline['versions'][$group] = $version;
            }
        }

        foreach (array_keys($baseline['versions'] ?? []) as $group) {
            if (! isset($versions[$group])) {
                $baseline['files'] = array_filter($baseline['files'], fn (string $path) => self::group($path) !== $group, ARRAY_FILTER_USE_KEY);
                unset($baseline['versions'][$group]);
            }
        }

        self::saveBaseline($baseline);

        $result = [
            'changed' => array_values(array_keys(array_filter(array_intersect_key($current, $baseline['files']), fn (string $hash, string $path) => $hash !== $baseline['files'][$path], ARRAY_FILTER_USE_BOTH))),
            'added' => array_values(array_keys(array_diff_key($current, $baseline['files']))),
            'removed' => array_values(array_keys(array_diff_key($baseline['files'], $current))),
            'checked_at' => now()->toIso8601String(),
            'baseline' => count($baseline['files']),
        ];

        $stored = array_map(fn ($v) => is_array($v) ? array_slice($v, 0, self::LIST_LIMIT) : $v, $result);
        $stored['counts'] = ['changed' => count($result['changed']), 'added' => count($result['added']), 'removed' => count($result['removed'])];
        $previous = (array) app(Settings::class)->get(self::STATE, []);
        $fingerprint = sha1(json_encode([$result['changed'], $result['added'], $result['removed']]));
        $stored['notified'] = $previous['notified'] ?? null;

        if ($notify && self::problems($stored) > 0 && $fingerprint !== ($previous['notified'] ?? null)) {
            self::notify($stored);
            $stored['notified'] = $fingerprint;
        }

        app(Settings::class)->set(self::STATE, $stored);

        return $result;
    }

    /** Takes the files as they are now as the trusted state, after staff have checked a reported change. */
    public static function accept(): void
    {
        self::saveBaseline(['versions' => self::versions(), 'files' => self::scan()]);
        app(Settings::class)->set(self::STATE, []);
    }

    public static function last(): array
    {
        return (array) app(Settings::class)->get(self::STATE, []);
    }

    public static function problems(array $state): int
    {
        return array_sum(array_map('intval', (array) ($state['counts'] ?? [])));
    }

    /** @return array<string, string> relative path => sha256 */
    public static function scan(): array
    {
        $root = self::root();
        $files = [];

        foreach (['plugins', 'themes'] as $top) {
            if (! is_dir($root.'/'.$top)) {
                continue;
            }

            foreach (self::walk($root, $top) as $relative) {
                $hash = @hash_file('sha256', $root.'/'.$relative);

                if ($hash !== false) {
                    $files[$relative] = $hash;
                }
            }
        }

        ksort($files);

        return $files;
    }

    /** "plugin:<slug>" or "theme:<slug>" with the version installed now. */
    public static function versions(): array
    {
        $versions = [];

        foreach (['plugin' => ['plugins', 'plugin.json'], 'theme' => ['themes', 'theme.json']] as $kind => [$dir, $manifest]) {
            foreach (glob(self::root().'/'.$dir.'/*/'.$manifest) ?: [] as $path) {
                $data = json_decode((string) @file_get_contents($path), true);
                $versions[$kind.':'.basename(dirname($path))] = (string) (is_array($data) ? ($data['version'] ?? '') : '');
            }
        }

        return $versions;
    }

    public static function group(string $path): string
    {
        if (preg_match('#^(plugins|themes)/([^/]+)/#', $path, $m)) {
            return ($m[1] === 'plugins' ? 'plugin:' : 'theme:').$m[2];
        }

        return 'core';
    }

    /** @return \Generator<string> */
    public static function walk(string $root, string $relative): \Generator
    {
        $dir = $relative === '' ? $root : $root.'/'.$relative;

        foreach (@scandir($dir) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }

            $path = $relative === '' ? $name : $relative.'/'.$name;

            if (in_array($path, self::SKIP, true) || is_link($dir.'/'.$name)) {
                continue;
            }

            if (is_dir($dir.'/'.$name)) {
                yield from self::walk($root, $path);
            } elseif (self::watched($name)) {
                yield $path;
            }
        }
    }

    private static function watched(string $name): bool
    {
        $name = strtolower($name);

        return in_array(pathinfo($name, PATHINFO_EXTENSION), self::EXTENSIONS, true) || $name === '.htaccess' || $name === '.user.ini';
    }

    private static function baseline(): ?array
    {
        $data = File::exists(self::baselinePath()) ? json_decode((string) File::get(self::baselinePath()), true) : null;

        return is_array($data) && isset($data['files']) && is_array($data['files']) ? $data + ['versions' => []] : null;
    }

    private static function saveBaseline(array $baseline): void
    {
        File::ensureDirectoryExists(dirname(self::baselinePath()));
        File::put(self::baselinePath(), (string) json_encode($baseline, JSON_UNESCAPED_SLASHES));
    }

    /** Sends a security alert to the alert address, or to every administrator. */
    public static function mail(string $subject, array $lines): void
    {
        $to = SecurityConfig::recipients();

        if ($to === []) {
            return;
        }

        $lines[] = '';
        $lines[] = __('qalam-security::messages.integrity_mail_outro', ['url' => url('/admin/qalam-security')]);

        try {
            Mail::raw(implode("\n", $lines), fn ($m) => $m->to(array_values($to))->subject($subject));
        } catch (Throwable $e) {
            report($e);
        }
    }

    private static function notify(array $state): void
    {
        $lines = [__('qalam-security::messages.integrity_mail_intro', ['site' => url('/')]), ''];

        foreach (['changed', 'added', 'removed'] as $kind) {
            foreach (array_slice((array) ($state[$kind] ?? []), 0, 20) as $path) {
                $lines[] = __('qalam-security::messages.integrity_'.$kind).': '.$path;
            }
        }

        self::mail(__('qalam-security::messages.integrity_mail_subject'), $lines);
    }
}
