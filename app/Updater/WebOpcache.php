<?php

declare(strict_types=1);

namespace App\Updater;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * An update finished from the console (cron, the automatic security update, a deploy job) can only clear
 * the console's own opcache. The web server keeps its compiled copies of the replaced files and can mix
 * them with new ones until they expire, so the console asks the site itself, with a one-time token
 * that only exists on disk for that request, to clear the web server's opcache.
 */
final class WebOpcache
{
    public static function tokenPath(): string
    {
        return storage_path('app/qalam/opcache-reset.token');
    }

    public static function resetFromConsole(): void
    {
        if (! app()->runningInConsole()) {
            return;
        }

        $token = Str::random(48);

        if (! is_dir(dirname(self::tokenPath())) || @file_put_contents(self::tokenPath(), $token, LOCK_EX) !== strlen($token)) {
            return;
        }

        try {
            Http::connectTimeout(3)->timeout(5)->withoutRedirecting()->asForm()->post(url('/qalam/opcache-reset'), ['token' => $token]);
        } catch (Throwable) {
        } finally {
            @unlink(self::tokenPath());
        }
    }

    public static function accept(string $token): bool
    {
        $expected = @file_get_contents(self::tokenPath());

        if (! is_string($expected) || strlen($expected) !== 48 || ! hash_equals($expected, $token)) {
            return false;
        }

        @unlink(self::tokenPath());
        Updater::resetOpcache();

        return true;
    }
}
