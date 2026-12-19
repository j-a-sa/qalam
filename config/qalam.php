<?php

return [

    'version' => '1.0.0-rc.5',

    'force_installed' => env('QALAM_FORCE_INSTALLED'),

    'safe_mode' => env('QALAM_SAFE_MODE', false),
    'hook_debug' => (bool) env('QALAM_HOOK_DEBUG', false),

    'webhooks_allow_private' => (bool) env('QALAM_WEBHOOKS_ALLOW_PRIVATE', false),

    'hook_failure_threshold' => (int) env('QALAM_HOOK_FAILURE_THRESHOLD', 5),

    // Seconds a request waits for another one to finish re-activating an upgraded plugin before answering 503.
    'plugin_upgrade_wait' => (float) env('QALAM_PLUGIN_UPGRADE_WAIT', 5),

    'installed_marker' => storage_path('app/qalam/installed.json'),

    'env_path' => base_path('.env'),

    'market_api' => env('QALAM_MARKET_API', 'https://api.qalamcms.com/api/v1'),

    'updates' => [
        'health_check' => (bool) env('QALAM_UPDATE_HEALTH_CHECK', true),
    ],

    'core_modules' => ['qalam-security', 'qalam-cache', 'qalam-smtp', 'qalam-seo', 'qalam-cookie-consent', 'qalam-image-optimizer', 'qalam-backup', 'qalam-social-share'],

    'core_modules_on_install' => ['qalam-security', 'qalam-cache', 'qalam-smtp', 'qalam-seo'],

    'market_url' => env('QALAM_MARKET_URL', 'https://qalamcms.com/market'),

    'developer_url' => env('QALAM_DEVELOPER_URL', 'https://qalamcms.com/developer'),

    'demo_url' => env('QALAM_DEMO_URL', 'https://demo.qalamcms.com'),

    // Maintenance tools run in chunks driven by the Tools page. Turn this on only when a real queue worker runs.
    'tools_queue' => (bool) env('QALAM_TOOLS_QUEUE', false),
    'update_queue' => (bool) env('QALAM_UPDATE_QUEUE', false),

    'trusted_proxies' => trim((string) env('QALAM_TRUSTED_PROXIES', '')),

    'auto_optimize' => (bool) env('QALAM_AUTO_OPTIMIZE', true),

    'object_cache' => [
        'driver' => env('QALAM_OBJECT_CACHE', 'auto'),
        'redis' => filled(env('REDIS_HOST')),
    ],

    'search' => [
        'engine' => env('QALAM_SEARCH_ENGINE'),
        'path' => env('QALAM_SEARCH_PATH', storage_path('app/search')),
        'meilisearch' => [
            'host' => env('MEILISEARCH_HOST'),
            'key' => env('MEILISEARCH_KEY'),
        ],
    ],

    'demo' => [
        'enabled' => (bool) env('QALAM_DEMO', false),
        'email' => env('QALAM_DEMO_EMAIL', 'demo@qalamcms.com'),
        'password' => env('QALAM_DEMO_PASSWORD', 'qalam-demo-2026'),
        // A public administrator: sees every screen, but only content can be changed (see App\Demo\DemoGuard).
        'admin_email' => env('QALAM_DEMO_ADMIN_EMAIL', 'demo-admin@qalamcms.com'),
        'admin_password' => env('QALAM_DEMO_ADMIN_PASSWORD', 'qalam-admin-2026'),
        'reset_at' => env('QALAM_DEMO_RESET_AT', '03:40'),
        // In demo mode mail is only sent when every recipient is on this domain (see DemoGuard).
        'mail_domain' => env('QALAM_DEMO_MAIL_DOMAIN', 'qalamcms.com'),
    ],

    'locales' => [
        'ar' => ['name' => 'العربية', 'dir' => 'rtl'],
        'en' => ['name' => 'English', 'dir' => 'ltr'],
    ],

    'requirements' => [
        'php' => '8.4.1',
        'extensions' => ['pdo', 'pdo_mysql', 'mbstring', 'openssl', 'tokenizer', 'xml', 'ctype', 'json', 'fileinfo', 'curl', 'zip', 'intl'],
        'image_extensions' => ['gd', 'imagick'],
        'writable' => ['storage', 'storage/app', 'storage/framework', 'storage/logs', 'bootstrap/cache', 'public/uploads', 'public/themes', 'plugins', 'themes'],
    ],

    'roles' => ['admin', 'editor', 'author'],

    'permissions' => [
        'admin' => ['*'],
        'editor' => [
            'access admin',
            'posts.view_any', 'posts.create', 'posts.edit_any', 'posts.publish', 'posts.delete_any',
            'pages.manage',
            'taxonomies.manage',
            'media.manage',
            'menus.manage',
        ],
        'author' => [
            'access admin',
            'posts.view_any', 'posts.create', 'posts.edit_own', 'posts.publish_own', 'posts.delete_own',
            'media.upload',
        ],
        'contributor' => [
            'access admin',
            'posts.view_any', 'posts.create', 'posts.edit_own', 'posts.delete_own',
        ],
    ],

    'all_permissions' => [
        'access admin',
        'users.manage',
        'settings.manage',
        'plugins.manage',
        'themes.manage',
        'updates.manage',
        'posts.view_any', 'posts.create', 'posts.edit_any', 'posts.edit_own', 'posts.publish', 'posts.publish_own', 'posts.delete_any', 'posts.delete_own',
        'pages.manage',
        'taxonomies.manage',
        'media.manage', 'media.upload',
        'menus.manage',
        'sales.manage', 'customers.manage', 'newsletter.send',
    ],

];
