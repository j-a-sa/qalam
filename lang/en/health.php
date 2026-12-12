<?php

return [
    'title' => 'Site health',
    'lead' => 'What keeps this site safe and working, checked now.',
    'all_good' => 'Everything looks good',
    'problems' => '{1} One thing needs your attention|[2,*] :count things need your attention',
    'system_info' => 'Full system information',
    'open' => 'Open',
    'unknown' => 'Could not be checked. The details are in the error log.',
    'check_updates' => 'Check for updates',
    'check_failed' => 'Could not reach the update server. Try again later.',
    'test_mail' => 'Send test email',
    'test_mail_subject' => 'Test email from your Qalam site',
    'test_mail_body' => 'If you received this, your site can send email.',
    'test_mail_sent' => 'Sent to :email. Check the inbox and the spam folder.',
    'test_mail_failed' => 'The test email could not be sent',
    'test_mail_failed_help' => 'Check the mail settings. The details are in the error log.',
    'test_mail_wait' => 'Too many test emails. Try again in a few minutes.',
    'status' => [
        'ok' => 'Good',
        'warning' => 'Check',
        'danger' => 'Fix now',
    ],
    'checks' => [
        'version' => 'Qalam version',
        'scheduler' => 'Scheduled tasks (cron)',
        'mail' => 'Email',
        'backup' => 'Backups',
        'two_factor' => 'Two-factor sign-in (your account)',
        'https' => 'HTTPS',
        'debug' => 'Debug mode',
        'storage' => 'Writable folders',
        'php' => 'PHP',
        'plugins' => 'Plugin folders',
    ],
    'version' => [
        'current' => 'Qalam :version is the newest version.',
        'available' => 'Qalam :version is available. This site runs :current.',
        'security' => 'Qalam :version is a security update. This site runs :current. Update as soon as you can.',
    ],
    'scheduler' => [
        'ok' => 'Running. Last run :time.',
        'never' => 'Has never run. Add the cron job shown on the System info page, or updates, backups and scheduled posts will not run on time.',
        'stale' => 'Stopped. Last run :time. Check the cron job in your hosting panel.',
    ],
    'mail' => [
        'ok' => 'Email is set up (:mailer).',
        'off' => 'Email is not set up, so password resets and form notifications are not delivered. Set up SMTP in the settings.',
        'no_sendmail' => 'The server cannot send email with sendmail. Set up SMTP in the settings.',
    ],
    'backup' => [
        'off' => 'Scheduled backups are off. Choose a schedule on the Backups page.',
        'none' => 'No backup yet. Make the first backup.',
        'last' => 'Last backup :time.',
    ],
    'two_factor' => [
        'on' => 'Turned on for your account.',
        'off' => 'Turned off for your account. Turn it on in your profile to protect the admin.',
    ],
    'https' => [
        'on' => 'The site address uses HTTPS.',
        'off' => 'The site address does not use HTTPS, so passwords are sent unencrypted. Install a certificate and change the address.',
    ],
    'debug' => [
        'off' => 'Off.',
        'on' => 'On. Visitors can see error details. Set APP_DEBUG=false in the .env file.',
    ],
    'storage' => [
        'ok' => 'Qalam can write to its folders.',
        'blocked' => 'Qalam cannot write to: :paths. Fix the folder permissions.',
    ],
    'php' => [
        'ok' => 'PHP :version.',
        'old' => 'PHP :version is too old. Qalam needs :min or newer.',
    ],
    'plugins' => [
        'ok' => 'Every folder in plugins/ is a valid plugin.',
        'broken' => 'These folders in plugins/ have a missing or broken plugin.json and are ignored: :folders. Reinstall them or delete the folders.',
    ],
];
