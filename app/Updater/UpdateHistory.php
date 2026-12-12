<?php

declare(strict_types=1);

namespace App\Updater;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UpdateHistory extends Model
{
    public const STARTED = 'started';

    public const SUCCEEDED = 'succeeded';

    public const ROLLED_BACK = 'rolled_back';

    public const FAILED = 'failed';

    protected $table = 'update_history';

    protected $fillable = ['from_version', 'to_version', 'status', 'backup_path', 'log', 'user_id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
