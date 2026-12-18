<?php

return [
    'demo' => [
        'title' => 'Try the dashboard with one of the demo accounts',
        'as_admin' => 'Administrator',
        'admin_note' => 'Nearly full access: content, settings, themes, marketplace plugins and users.',
        'as_editor' => 'Editor',
        'editor_note' => 'Writes posts and pages, manages media and menus.',
        'email' => 'Email',
        'password' => 'Password',
        'fill' => 'Fill in the demo login',
        'reset_note' => 'The demo site resets automatically every night.',
        'banner' => 'You are on the demo site as an editor. Add posts, pages, media and menus freely; everything is reset every night.',
        'banner_admin' => 'You are on the demo site as an administrator. Try everything: content, settings, themes, marketplace plugins and users. Only changing the domain, core updates and plugin ZIP uploads are off. Everything is put back automatically every night.',
        'blocked' => 'This action is not available on the demo site.',
    ],
    'nav' => [
        'content' => 'Content',
        'appearance' => 'Appearance',
        'system' => 'System',
        'maintenance_tools' => 'Maintenance & Tools',
        'site' => 'Site',
        'sales' => 'Sales',
        'bookings' => 'Bookings',
        'memberships' => 'Memberships',
    ],

    'hubs' => [
        'extensions' => 'Extensions',
        'settings' => 'Settings',
    ],

    'feature_off' => [
        'notice' => ':name is off. Nothing new is recorded here until it is turned on; what was saved before is kept.',
        'turn_on' => 'Open its settings to turn it on',
    ],

    'features' => [
        'title' => 'Built-in features',
        'lead' => 'Features that are part of Qalam itself: they update with it, cannot be removed, and you can turn off what you do not need.',
        'on' => 'On',
        'off' => 'Off',
        'stopped' => 'Stopped after an error',
        'paused' => 'Paused by safe mode',
        'open' => 'Open',
        'settings' => 'Settings',
        'turned_on' => ':name is on.',
        'turned_off' => ':name is off.',
        'failed' => 'Could not turn it on',
        'confirm_off' => 'Turn off :name? Its settings and data are kept.',
    ],

    'chrome' => [
        'version' => 'Qalam :version',
        'view_site' => 'View site',
        'notifications' => 'Notifications',
        'nothing_new' => 'Nothing needs your attention.',
    ],

    'attention' => [
        'advisory' => 'Security advisory: :title',
        'failed_plugins' => '{1} A plugin was turned off after an error|[2,*] :count plugins were turned off after an error',
        'update' => 'Qalam :version is available',
        'update_security' => 'Security update: Qalam :version is available',
    ],

    'roles' => [
        'admin' => 'Administrator',
        'editor' => 'Editor',
        'author' => 'Author',
        'contributor' => 'Contributor',
    ],

    'users' => [
        'singular' => 'User',
        'plural' => 'Users',
        'name' => 'Name',
        'email' => 'Email',
        'role' => 'Role',
        'password' => 'Password',
        'slug' => 'Author page address',
        'slug_help' => 'The author page with their posts appears at :path once they publish a post.',
        'slug_segment' => 'address',
        'bio' => 'Bio',
        'last_login' => 'Last login',
    ],

    'profile' => [
        'locale' => 'Admin panel language',
    ],
];
