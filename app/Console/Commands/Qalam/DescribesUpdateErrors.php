<?php

declare(strict_types=1);

namespace App\Console\Commands\Qalam;

use Illuminate\Support\Facades\Lang;

trait DescribesUpdateErrors
{
    protected function updateError(string $code): string
    {
        $key = 'updates.errors.'.explode(':', $code)[0];

        return Lang::has($key) ? __($key) : __('updates.errors.generic', ['code' => $code]);
    }
}
