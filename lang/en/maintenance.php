<?php

return [
    'title' => 'Maintenance mode',
    'navigation' => 'Maintenance mode',
    'save' => 'Save',
    'saved' => 'Maintenance settings saved.',

    'off_notice' => 'Maintenance mode is off. The page content, appearance and access settings below are kept and apply when you turn it on.',

    'sections' => [
        'mode' => 'Mode',
        'content' => 'Page content',
        'content_help' => 'Leave a field empty to use the built-in text for that language.',
        'appearance' => 'Appearance',
        'appearance_help' => 'The page uses the active theme\'s colours, font and the site logo (light logo first).',
        'access' => 'Who can still see the site',
        'access_help' => 'Anyone who can sign in to the admin panel always sees the real site.',
    ],

    'fields' => [
        'mode' => 'Mode',
        'modes' => [
            'off' => 'Off — site is public',
            'maintenance' => 'Maintenance (503, search engines come back later)',
            'coming_soon' => 'Coming soon (200, not indexed)',
        ],
        'title' => 'Heading (:language)',
        'message' => 'Message (:language)',
        'launch_at' => 'Launch / back-online date',
        'launch_at_help' => 'Shows a countdown. In maintenance mode it also sets Retry-After. Site time zone.',
        'auto_off' => 'Switch coming-soon off automatically at the launch date',
        'retry_after' => 'Retry-After (minutes)',
        'retry_after_help' => 'Sent with the 503 when no future date is set.',
        'background' => 'Background colour',
        'background_help' => 'Leave empty to use the theme\'s primary colour.',
        'contact' => 'Contact e-mail or phone (optional)',
        'allowed_ips' => 'Allowed IP addresses',
        'allowed_ips_help' => 'One IP or CIDR range per line (e.g. 203.0.113.7 or 10.0.0.0/8). Your current IP: :ip',
        'preview_url' => 'Private preview link',
        'preview_url_help' => 'Share it with your team: it opens the full site for 7 days on that browser. Rotate it to revoke every link and cookie handed out.',
    ],

    'actions' => [
        'rotate' => 'Rotate preview link',
        'rotated' => 'A new preview link was created. Old links and preview cookies no longer work.',
        'view_site' => 'View site',
    ],

    'auto_notice' => 'Maintenance mode was switched on automatically (:reason) and will switch off when it finishes.',
    'reasons' => [
        'core-update' => 'core update',
        'migrations' => 'database migration',
        'plugin-install' => 'plugin installation',
        'plugin-migrations' => 'plugin migration',
    ],

    'badge' => [
        'maintenance' => 'Maintenance mode is on',
        'coming_soon' => 'Coming-soon mode is on',
        'automatic' => 'Maintenance mode is on (automatic)',
    ],

    'legacy_notice' => 'The "Maintenance & Coming Soon" plugin has been merged into Qalam core. Your settings were moved to System → Maintenance & Tools → Maintenance mode; you can delete the plugin.',

    'page' => [
        'maintenance_title' => 'Down for maintenance',
        'maintenance_message' => 'We are making quick improvements and will be back shortly. Thank you for your patience.',
        'maintenance_badge' => 'Maintenance',
        'coming_soon_title' => 'Coming soon',
        'coming_soon_message' => 'We are preparing something new. Stay tuned for the launch.',
        'coming_soon_badge' => 'Coming soon',
        'days' => 'Days',
        'hours' => 'Hours',
        'minutes' => 'Minutes',
        'seconds' => 'Seconds',
        'contact' => 'Contact:',
    ],
];
