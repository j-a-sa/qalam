<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Marketplace\PackageOrigin;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * For pages with an "upload a ZIP" form: holds back a package the market has not signed until the
 * administrator confirms it with installUnsigned(), or drops it with cancelUnsigned().
 */
trait ChecksPackageOrigin
{
    /** @var array{state: string, slug: ?string, version: ?string}|null the package waiting for confirmation */
    public ?array $unsigned = null;

    private bool $unsignedConfirmed = false;

    protected function packageCleared(string $file, string $type): bool
    {
        if ($this->unsignedConfirmed) {
            return true;
        }

        $origin = app(PackageOrigin::class)->check($file, $type);

        if ($origin['state'] === PackageOrigin::SIGNED) {
            $this->unsigned = null;

            return true;
        }

        $this->unsigned = $origin;

        return false;
    }

    public function installUnsigned(): void
    {
        abort_unless($this->unsigned !== null, 404);

        $this->unsignedConfirmed = true;

        try {
            app()->call([$this, 'installPackage']);
        } finally {
            $this->unsignedConfirmed = false;
            $this->unsigned = null;
        }
    }

    public function cancelUnsigned(): void
    {
        try {
            $path = $this->form->getState()['package'] ?? null;

            if (is_string($path) && $path !== '') {
                Storage::disk('local')->delete($path);
            }
        } catch (Throwable) {
        }

        $this->unsigned = null;
        $this->form->fill();
    }
}
