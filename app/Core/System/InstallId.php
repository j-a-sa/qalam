<?php

declare(strict_types=1);

namespace App\Core\System;

use App\Core\Settings\Settings;
use Illuminate\Support\Str;

class InstallId
{
    public const SETTING = 'site.install_id';

    public function __construct(private readonly Settings $settings) {}

    public function get(): string
    {
        $id = $this->settings->get(self::SETTING);

        if (is_string($id) && preg_match('/^[0-9A-Za-z]{26}$/', $id)) {
            return $id;
        }

        $id = (string) Str::ulid();
        $this->settings->set(self::SETTING, $id);

        return $id;
    }

    public function hash(): string
    {
        return hash('sha256', 'qalam-market|'.$this->get());
    }
}
