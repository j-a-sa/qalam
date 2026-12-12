<?php

declare(strict_types=1);

namespace App\Installer;

use RuntimeException;

class EnvironmentWriter
{
    public function __construct(private ?string $path = null)
    {
        $this->path ??= config('qalam.env_path');
    }

    public function path(): string
    {
        return (string) $this->path;
    }

    /** Raw contents of the file, or '' when it does not exist yet. */
    public function read(): string
    {
        return is_file($this->path) ? (string) file_get_contents($this->path) : '';
    }

    /** The unquoted value of one key, or null when the key is missing. */
    public function get(string $key): ?string
    {
        if (! preg_match('/^'.preg_quote($key, '/').'=([^\r\n]*)(?=\r?$)/m', $this->read(), $m)) {
            return null;
        }

        $value = trim($m[1]);

        if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'") && str_ends_with($value, $value[0])) {
            $value = substr($value, 1, -1);
        }

        return $value;
    }

    /**
     * Sets or appends the given keys. Every other line (comments, blank lines, line endings)
     * is kept exactly as it was.
     */
    public function set(array $values): void
    {
        $contents = $this->read();

        foreach ($values as $key => $value) {
            $line = $key.'='.$this->format($value);
            $pattern = '/^'.preg_quote($key, '/').'=[^\r\n]*(?=\r?$)/m';

            if (preg_match($pattern, $contents)) {
                $contents = preg_replace_callback($pattern, fn () => $line, $contents, 1);
            } else {
                $contents = rtrim($contents, "\n")."\n".$line."\n";
            }
        }

        $this->write($contents);
    }

    /**
     * Writes the whole file atomically: a temporary file next to it, then a rename, so a
     * crash or a concurrent request never sees a half-written .env.
     */
    public function write(string $contents): void
    {
        $target = is_link($this->path) ? (realpath($this->path) ?: $this->path) : $this->path;
        $temp = dirname($target).DIRECTORY_SEPARATOR.'.'.basename($target).'.'.bin2hex(random_bytes(6)).'.tmp';

        if (@file_put_contents($temp, $contents, LOCK_EX) === strlen($contents)) {
            if (is_file($target)) {
                @chmod($temp, fileperms($target) & 0777);
            }

            if (@rename($temp, $target)) {
                return;
            }
        }

        @unlink($temp);

        // The folder is not writable (or rename is blocked): fall back to an in-place write.
        if (@file_put_contents($target, $contents, LOCK_EX) === false) {
            throw new RuntimeException('Unable to write environment file.');
        }
    }

    private function format(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        $value = (string) $value;

        if ($value === '') {
            return '';
        }

        if (preg_match('/^[A-Za-z0-9_.:\/\-+=@]+$/', $value)) {
            return $value;
        }

        return '"'.str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $value).'"';
    }
}
