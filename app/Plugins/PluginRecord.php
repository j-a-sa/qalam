<?php

declare(strict_types=1);

namespace App\Plugins;

use Illuminate\Database\Eloquent\Model;

class PluginRecord extends Model
{
    public const INSTALLED = 'installed';

    public const ACTIVE = 'active';

    public const INACTIVE = 'inactive';

    public const FAILED = 'failed';

    protected $table = 'plugins';

    protected $fillable = ['slug', 'version', 'status', 'last_error', 'failed_at', 'activated_at'];

    protected function casts(): array
    {
        return [
            'failed_at' => 'datetime',
            'activated_at' => 'datetime',
        ];
    }
}
