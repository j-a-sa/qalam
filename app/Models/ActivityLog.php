<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Audit\Audit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The audit log. Any feature can record an entry:
 *
 *     ActivityLog::record('tools.replace_url', 'tool_run:12', ['affected' => 40]);
 *
 * Who, from where (web, api, cli or system), the address and the browser are filled in by Audit.
 * Recording never throws: a missing table (migrations not run yet) or a database error is reported and ignored.
 */
class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'activity_log';

    protected $fillable = ['user_id', 'user_name', 'source', 'action', 'subject', 'subject_type', 'subject_id', 'properties', 'changes', 'ip', 'user_agent'];

    protected function casts(): array
    {
        return ['properties' => 'array', 'changes' => 'array'];
    }

    public static function record(string $action, ?string $subject = null, array $properties = [], User|int|null $user = null): ?self
    {
        return Audit::record($action, $subject, $properties, user: $user);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
