<?php

declare(strict_types=1);

namespace App\Core\Security;

use App\Core\Audit\Audit;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/** The signed-in sessions of one person, read from the database session store, and ending them remotely. */
final class UserSessions
{
    public static function available(): bool
    {
        try {
            return config('session.driver') === 'database' && Schema::hasTable((string) config('session.table', 'sessions'));
        } catch (Throwable) {
            return false;
        }
    }

    /** @return list<array{id: string, ip: ?string, browser: string, last_active: Carbon, current: bool}> */
    public static function forUser(User $user): array
    {
        if (! self::available()) {
            return [];
        }

        $current = session()->getId();

        return DB::table((string) config('session.table', 'sessions'))
            ->where('user_id', $user->getKey())
            ->orderByDesc('last_activity')
            ->limit(50)
            ->get(['id', 'ip_address', 'user_agent', 'last_activity'])
            ->map(fn ($row) => [
                'id' => (string) $row->id,
                'ip' => $row->ip_address,
                'browser' => UserAgent::describe($row->user_agent),
                'last_active' => Carbon::createFromTimestamp((int) $row->last_activity),
                'current' => hash_equals((string) $row->id, (string) $current),
            ])->all();
    }

    public static function end(User $user, string $id): bool
    {
        if (! self::available() || hash_equals($id, (string) session()->getId())) {
            return false;
        }

        $ended = DB::table((string) config('session.table', 'sessions'))->where('user_id', $user->getKey())->where('id', $id)->delete() > 0;

        if ($ended) {
            Audit::record('auth.session_ended', $user);
        }

        return $ended;
    }

    /** Ends every other session and the "remember me" cookies of every browser, keeping this one signed in. */
    public static function endOthers(User $user): int
    {
        $count = self::available()
            ? DB::table((string) config('session.table', 'sessions'))->where('user_id', $user->getKey())->where('id', '!=', session()->getId())->delete()
            : 0;

        $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();

        Audit::record('auth.sessions_ended', $user, ['count' => $count]);

        return $count;
    }
}
