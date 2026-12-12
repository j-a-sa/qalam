<?php

return [
    'heading' => 'Export and import',
    'description' => 'Move the whole site to another Qalam site, or keep a copy in an open format: posts, pages, custom content, translations, categories, tags, custom fields, menus, users (without passwords), settings (without passwords and keys) and media.',
    'export' => [
        'button' => 'Export the site',
        'list' => 'Ready to download',
        'none' => 'No exports yet.',
        'download' => 'Download',
        'kept' => 'The last :count exports are kept on the server.',
        'cli' => 'For large sites, run qalam:export on the server.',
    ],
    'import' => [
        'file' => 'Export file (ZIP)',
        'users' => 'Add users that are not on this site (they choose a new password with "Forgot password")',
        'settings' => 'Use the settings in the file (this site keeps its own passwords and keys)',
        'button' => 'Import',
        'confirm' => 'Import this file into the site? Content that already exists here is kept as it is.',
        'note' => 'Nothing on this site is overwritten: posts, terms, users and menus that already exist are linked to, not replaced. Links to the old address are changed to this site\'s address.',
        'needs_file' => 'Choose an export file first.',
    ],
    'result' => [
        'created' => 'Added',
        'existing' => 'Already here',
    ],
    'collections' => [
        'users' => 'Users',
        'categories' => 'Categories',
        'tags' => 'Tags',
        'content_types' => 'Content types',
        'field_groups' => 'Field groups',
        'taxonomies' => 'Taxonomies',
        'terms' => 'Terms',
        'media' => 'Media',
        'posts' => 'Posts and pages',
        'menus' => 'Menus',
        'settings' => 'Settings',
    ],
    'errors' => [
        'zip' => 'The ZIP file could not be written.',
        'not_zip' => 'This is not a ZIP file that can be read.',
        'not_export' => 'This ZIP is not a Qalam export (manifest.json is missing or not in the qalam-export format).',
        'version' => 'This export uses version :version of the format, which this Qalam cannot read. Update Qalam and try again.',
        'too_many' => 'This ZIP has too many files.',
        'unsafe' => 'This ZIP has an unsafe file name: :name',
    ],
];
