<?php

return [
    'title' => 'Install Qalam',
    'footer' => 'Qalam by Jumaat Alamal',
    'start' => 'Start installation',
    'next' => 'Next',
    'back' => 'Back',
    'recheck' => 'Check again',

    'welcome' => [
        'heading' => 'Welcome to Qalam',
        'lead' => 'This wizard walks you through installing the CMS on your hosting.',
        'need_nothing' => 'Nothing to buy and nothing to register: Qalam is free.',
        'need_db' => 'A MySQL or MariaDB database with its username and password (cPanel → MySQL Databases). To try Qalam on your own computer, SQLite needs nothing.',
        'need_cron' => 'The ability to add one cron job after installation.',
    ],

    'requirements' => [
        'heading' => 'Requirements check',
        'lead' => 'Making sure your hosting supports everything Qalam needs.',
        'failed' => 'Some requirements are missing. Enable them in cPanel → Select PHP Version or contact your host, then check again.',
        'groups' => [
            'php' => 'PHP version',
            'extensions' => 'PHP extensions',
            'writable' => 'Writable folders',
        ],
    ],

    'database' => [
        'heading' => 'Database',
        'lead' => 'Enter the connection details of the database you created.',
        'driver' => 'Database type',
        'sqlite' => 'SQLite (local testing only)',
        'host' => 'Host',
        'port' => 'Port',
        'name' => 'Database name',
        'username' => 'Username',
        'password' => 'Password',
        'cpanel_hint' => 'On cPanel the name usually looks like: account_dbname',
        'name_invalid' => 'Use only English letters, numbers, dots, dashes and underscores in the database name.',
        'sqlite_hint' => 'A file name only, without a path, e.g. qalam. The file is created in the database folder.',
        'submit' => 'Connect and create tables',
        'failed' => 'Could not connect to the database: :error',
        'version_unsupported' => 'Database version (:version) is not supported. MySQL 5.7 or MariaDB 10.3+ is required.',
    ],

    'site' => [
        'heading' => 'Site and admin account',
        'lead' => 'Your basic site details and the first administrator account.',
        'title' => 'Site name',
        'url' => 'Site URL',
        'url_hint' => 'The full site address, starting with https://.',
        'default_locale' => 'Default language',
        'admin_heading' => 'Administrator',
        'admin_name' => 'Name',
        'admin_email' => 'Email',
        'admin_password' => 'Password',
        'admin_password_confirmation' => 'Confirm password',
        'password_hint' => 'At least 10 characters, with letters and numbers.',
        'finish' => 'Finish installation',
        'email_taken' => 'An account with this email already exists in the database. Use a different email.',
    ],

    'in_progress' => 'Installation is in progress in another browser session.',

    'license' => [
        'notice' => 'Qalam is free software under the GNU General Public License, version 2 or later. Update checks and Qalam Market send only the Qalam version, the installed plugins and themes with their versions and which of them are switched on, and an anonymous install code; the domain is sent only if you connect the site to Qalam Market.',
        'link' => 'About the license',
        'url' => 'https://qalamcms.com/license',
    ],

    'done' => [
        'heading' => 'Installation complete 🎉',
        'lead' => 'Your site is ready. One last step: add this cron job in cPanel → Cron Jobs.',
        'cron' => 'Once per minute:',
        'view_site' => 'View site',
        'go_admin' => 'Go to dashboard',
        'lead_windows' => 'Your site is ready. Scheduled tasks need one more thing on this computer: keep this command running in a terminal, or add it to Task Scheduler.',
        'cron_windows' => 'Runs the scheduled tasks every minute:',
    ],
    'menu' => [
        'name' => 'Main menu',
        'home' => 'Home',
    ],
];
