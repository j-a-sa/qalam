<?php

declare(strict_types=1);

namespace App\Contracts;

/**
 * Messages to the site's administrators.
 *
 * Stable public API: its methods and their meaning change only in a major release of Qalam (SemVer).
 * Plugins type-hint this interface and resolve it from the container (app(AdminNotifier::class)); a plugin may
 * bind its own implementation in its register step.
 */
interface AdminNotifier
{
    /** @return list<string> the valid email addresses of the administrators */
    public function adminEmails(): array;

    /** Emails every administrator; the number of recipients, 0 when there are none or sending failed. */
    public function mailAdmins(string $subject, string $body): int;
}
