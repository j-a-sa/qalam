<?php

declare(strict_types=1);

namespace App\Api;

use RuntimeException;

final class ApiException extends RuntimeException
{
    public function __construct(
        public readonly int $status,
        public readonly string $problem,
        public readonly ?string $detail = null,
        public readonly array $extra = [],
    ) {
        parent::__construct($detail ?? $problem);
    }

    public static function missingAbility(string $ability): self
    {
        return new self(403, 'missing_ability', __('api.problems.missing_ability.detail', ['ability' => $ability]), ['ability' => $ability]);
    }

    public static function forbidden(?string $detail = null): self
    {
        return new self(403, 'forbidden', $detail);
    }

    public static function notFound(): self
    {
        return new self(404, 'not_found');
    }
}
