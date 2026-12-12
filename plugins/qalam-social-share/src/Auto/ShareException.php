<?php

namespace QalamSocialShare\Auto;

use RuntimeException;

/**
 * A share that did not go out. The message is shown to the admin, so it never carries a token or a
 * request address. "permanent" stops the retries; "reconnect" also marks the account as disconnected.
 */
final class ShareException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $permanent = false, public readonly bool $reconnect = false, public readonly ?int $retryAfter = null)
    {
        parent::__construct($message);
    }

    public static function retry(string $message, ?int $after = null): self
    {
        return new self($message, false, false, $after);
    }

    public static function permanent(string $message): self
    {
        return new self($message, true);
    }

    public static function reconnect(string $message): self
    {
        return new self($message, true, true);
    }
}
