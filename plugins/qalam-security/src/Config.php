<?php

namespace QalamSecurity;

use App\Core\Settings\Settings;

final class Config
{
    public const KEY = 'plugin.qalam-security';

    public static function defaults(): array
    {
        return [
            'login_slug' => '',
            'hide_powered_by' => true,
            'blocked_ips' => '',
            'blocked_countries' => [],
            'integrity' => true,
            'firewall' => 'block',
            'firewall_ban' => true,
            'malware' => true,
            'live_traffic' => false,
            'traffic_days' => 7,
            'anonymize_ip' => true,
        ];
    }

    public static function get(): array
    {
        $stored = app(Settings::class)->get(self::KEY, []);

        return array_replace(self::defaults(), is_array($stored) ? array_intersect_key($stored, self::defaults()) : []);
    }

    public static function save(array $values): void
    {
        app(Settings::class)->set(self::KEY, array_replace(self::get(), array_intersect_key($values, self::defaults())));
        self::writeBlockList();
    }

    /** The block list the page cache reads before Qalam starts, so blocked visitors never get a cached page. */
    public static function writeBlockList(): void
    {
        $config = self::get();
        $path = \App\Core\Cache\PageCacheServer::blockListPath(base_path());
        $list = ['ips' => Blocker::ips($config['blocked_ips']), 'countries' => Blocker::countries($config['blocked_countries'])];

        if ($list['ips'] === [] && $list['countries'] === []) {
            @unlink($path);

            return;
        }

        @mkdir(dirname($path), 0775, true);
        @file_put_contents($path, (string) json_encode($list), LOCK_EX);
    }
}
