<?php

declare(strict_types=1);

namespace App\Core\System;

use App\Contracts\AdminNotifier;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Throwable;

final class AdminMail implements AdminNotifier
{
    public function adminEmails(): array
    {
        return User::role('admin')->pluck('email')
            ->filter(fn ($email) => is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL))
            ->unique()->values()->all();
    }

    public function mailAdmins(string $subject, string $body): int
    {
        $to = $this->adminEmails();

        if ($to === []) {
            return 0;
        }

        try {
            Mail::raw($body, fn ($message) => $message->to($to)->subject($subject));
        } catch (Throwable $e) {
            report($e);

            return 0;
        }

        return count($to);
    }
}
