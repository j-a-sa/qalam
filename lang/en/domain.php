<?php

return [
    'action' => 'Change domain',
    'heading' => 'Move the site to a new domain',
    'description' => 'Use this after pointing the new domain at this hosting account (for example from new.example.com to example.com). The site address is updated and links that use the old address are rewritten.',
    'current' => 'Current address: :url',
    'url' => 'New site address',
    'url_help' => 'Full address with https://, e.g. https://example.com',
    'confirm' => 'Change domain',
    'open_new' => 'Open the new admin',

    'result' => [
        'done' => 'The site address is now :url.',
        'dry_run' => 'Dry run: nothing was changed. The site would move to :url.',
    ],

    'errors' => [
        'invalid_url' => 'Enter a full address such as https://example.com (no query string or #fragment).',
        'invalid_scheme' => 'The address must start with http:// or https://.',
        'invalid_host' => 'The domain name is not valid.',
        'same_url' => 'This is already the site address.',
        'env_not_writable' => 'The environment file (:path) is missing or not writable.',
        'env_write_failed' => 'Could not write the environment file (:path). Nothing was changed.',
        'busy' => 'A domain change is already running. Try again in a few minutes.',
    ],

    'steps' => [
        'plan' => 'Moving the site from :old to :new',
        'env_written' => 'APP_URL set to :url',
        'caches_cleared' => 'Config, route and view caches cleared',
        'cache_failed' => 'Could not run :command; run it manually',
        'content' => 'Content updated: :posts posts re-rendered, :links menu links rewritten',
        'content_failed' => 'Some content could not be updated; save the affected posts again',
        'page_cache' => 'Page cache flushed',
        'session_domain' => 'SESSION_DOMAIN is set to ":value"; update it in .env or admin sign-in will fail on the new domain',
        'next' => 'Next: open :url/admin and sign in again. Keep the old domain pointing here, or redirect it, until search engines pick up the new address.',
        'would_write' => 'Would set APP_URL=:url in :path',
        'would_clear' => 'Would clear config, route, view and page caches',
        'would_rewrite' => 'Would re-render stored post HTML and rewrite links that use the old address',
        'dry_run' => 'Dry run: no changes were made',
    ],
];
