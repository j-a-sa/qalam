<?php

declare(strict_types=1);

namespace App\Core\Security;

use RuntimeException;

/** A passkey could not be registered or checked; the message is safe to show. */
final class PasskeyException extends RuntimeException {}
