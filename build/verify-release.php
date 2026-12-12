<?php

/**
 * Usage: php build/verify-release.php <release zip> [expected version]
 *
 * Fails (exit 1) when a manifest hash does not match, the version differs, or a top-level
 * folder of public/ would be refused by the root .htaccess on sites that keep the whole
 * Qalam folder in public_html.
 */
[$self, $zipPath, $expected] = $argv + [null, null, null];

if (! $zipPath) {
    fwrite(STDERR, "usage: php build/verify-release.php <zip> [version]\n");
    exit(1);
}

$zip = new ZipArchive;

if ($zip->open($zipPath) !== true) {
    fwrite(STDERR, "cannot open {$zipPath}\n");
    exit(1);
}

$manifest = json_decode((string) $zip->getFromName('qalam/.qalam-manifest.json'), true);
$problems = [];

foreach ((array) ($manifest['files'] ?? []) as $path => $hash) {
    $data = $zip->getFromName('qalam/'.$path);

    if ($data === false || hash('sha256', $data) !== $hash) {
        $problems[] = 'hash mismatch: '.$path;
    }
}

if ($expected !== null && ($manifest['version'] ?? null) !== $expected) {
    $problems[] = 'version '.($manifest['version'] ?? '?').' instead of '.$expected;
}

preg_match_all('/^\s*RewriteRule\s+(\S+)\s+-\s+\[F/m', (string) $zip->getFromName('qalam/.htaccess'), $rules);
$publicDirs = [];

for ($i = 0; $i < $zip->numFiles; $i++) {
    if (preg_match('#^qalam/public/([^/]+)/#', (string) $zip->getNameIndex($i), $m)) {
        $publicDirs[$m[1]] = true;
    }
}

foreach (array_keys($publicDirs) as $dir) {
    foreach ($rules[1] as $rule) {
        if (preg_match('#'.$rule.'#i', $dir.'/x') === 1) {
            $problems[] = 'public/'.$dir.'/ is refused by the root .htaccess (rule '.$rule.') on public_html installs';
        }
    }
}

echo 'manifest files: '.count((array) ($manifest['files'] ?? [])).', public folders: '.implode(' ', array_keys($publicDirs)).', version: '.($manifest['version'] ?? '?')."\n";

if ($problems !== []) {
    fwrite(STDERR, implode("\n", $problems)."\n");
    exit(1);
}

echo "release verified\n";
