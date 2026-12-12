<?php

declare(strict_types=1);

namespace App\Domain;

final class ChangeDomainResult
{
    /**
     * @param  list<array{status: string, message: string}>  $steps
     */
    public function __construct(
        public readonly bool $ok,
        public readonly string $oldUrl,
        public readonly ?string $newUrl,
        public readonly array $steps,
        public readonly bool $dryRun = false,
        public readonly ?string $error = null,
    ) {}

    public function summary(): string
    {
        if ($this->ok) {
            return $this->dryRun
                ? __('domain.result.dry_run', ['url' => $this->newUrl])
                : __('domain.result.done', ['url' => $this->newUrl]);
        }

        return (string) $this->error;
    }
}
