<?php

use App\Api\Middleware\ApiDocsAccess;

return [
    'api_path' => 'api/v1',
    'api_domain' => null,
    'export_path' => 'storage/app/api.json',
    'info' => [
        'version' => 'v1',
        'description' => 'Qalam REST API: content, taxonomies, media, menus, users and settings. Public reads need no token; everything else uses a Bearer token created under API in the admin.',
    ],
    'ui' => [
        'title' => 'Qalam API',
    ],
    'middleware' => ['web', ApiDocsAccess::class],
];
