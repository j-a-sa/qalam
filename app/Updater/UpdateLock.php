<?php

declare(strict_types=1);

namespace App\Updater;

use RuntimeException;

/**
 * An exclusive, non-blocking lock on a file (flock). The operating system drops it the moment the
 * owning PHP process ends, so a request killed by a timeout, an out-of-memory error or a fatal error
 * never leaves the lock behind: whoever can take it next knows the previous owner is gone.
 *
 * Where the filesystem does not support flock (some network mounts), it falls back to an atomic
 * lock directory (mkdir succeeds for exactly one process). A process that dies keeps that one, so it
 * counts as abandoned after STALE_SECONDS and is then taken over: two updates can never overlap, and a
 * crash blocks updates for a limited time only.
 */
class UpdateLock
{
    /** Longer than any update run (download, backup, extraction, migrations). */
    public const STALE_SECONDS = 2 * 3600;

    /** @var resource|null */
    private $handle = null;

    /** True when this instance holds the fallback lock directory instead of an flock. */
    private bool $ownsFallback = false;

    public function __construct(private readonly string $path) {}

    public function acquire(): bool
    {
        if ($this->handle !== null || $this->ownsFallback) {
            return true;
        }

        $dir = dirname($this->path);

        if (! is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $handle = @fopen($this->path, 'c');

        if ($handle === false) {
            throw new RuntimeException('lock_failed');
        }

        if (! $this->lockFile($handle, $wouldBlock)) {
            fclose($handle);

            // Held by another process; or locks are unsupported here, then the lock directory decides.
            return $wouldBlock ? false : $this->acquireFallback();
        }

        $this->handle = $handle;

        return true;
    }

    public function release(): void
    {
        if ($this->ownsFallback) {
            @unlink($this->fallbackPath().'/owner');
            @rmdir($this->fallbackPath());
            $this->ownsFallback = false;
        }

        if ($this->handle === null) {
            return;
        }

        flock($this->handle, LOCK_UN);
        fclose($this->handle);
        $this->handle = null;
    }

    /** True while some process (this one included) holds the lock. */
    public function isHeld(): bool
    {
        if ($this->handle !== null || $this->ownsFallback) {
            return true;
        }

        $probe = new static($this->path);

        try {
            if ($probe->acquire()) {
                $probe->release();

                return false;
            }

            return true;
        } catch (RuntimeException) {
            return false;
        }
    }

    public function __destruct()
    {
        $this->release();
    }

    /**
     * flock() itself; $wouldBlock is true when another process holds the lock, false when the
     * filesystem cannot lock at all.
     *
     * @param  resource  $handle
     */
    protected function lockFile($handle, ?int &$wouldBlock): bool
    {
        $ok = flock($handle, LOCK_EX | LOCK_NB, $blocked);
        $wouldBlock = (int) $blocked;

        return $ok;
    }

    private function acquireFallback(): bool
    {
        $dir = $this->fallbackPath();

        for ($attempt = 0; $attempt < 2; $attempt++) {
            if (@mkdir($dir, 0755)) {
                @file_put_contents($dir.'/owner', json_encode(['pid' => getmypid(), 'at' => time()]));
                $this->ownsFallback = true;

                return true;
            }

            $since = @filemtime($dir);

            // Someone holds it and is not stale: refuse. A stale one (its owner crashed) is removed and
            // retried once; if another process took it over meanwhile, mkdir fails again and we refuse.
            if ($since === false) {
                continue; // released between mkdir and filemtime: try again
            }

            if ($since > time() - self::STALE_SECONDS) {
                return false;
            }

            @unlink($dir.'/owner');
            @rmdir($dir);
        }

        return false;
    }

    private function fallbackPath(): string
    {
        return $this->path.'.d';
    }
}
