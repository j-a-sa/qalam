<?php

return [
    App\Providers\AppServiceProvider::class,
    App\Providers\SystemHooksServiceProvider::class,
    App\Providers\SecurityServiceProvider::class,
    App\Content\ContentServiceProvider::class,
    App\Search\SearchServiceProvider::class,
    App\Plugins\PluginServiceProvider::class,
    App\Api\ApiServiceProvider::class,
    App\Providers\Filament\AdminPanelProvider::class,
];
