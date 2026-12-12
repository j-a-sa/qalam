<?php

declare(strict_types=1);

namespace App\Core\Media;

use Throwable;

/**
 * The rules file that stops Apache and LiteSpeed from running anything in public/uploads (PHP, CGI,
 * scripts), sends uploads with nosniff and sandboxes SVG files. Qalam writes it on install and update,
 * and qalam:doctor puts it back when it is missing or changed.
 */
final class UploadsFolder
{
    public const RULES = <<<'HTACCESS'
Options -Indexes -ExecCGI

<IfModule mod_php.c>
    php_flag engine off
</IfModule>
<IfModule mod_php7.c>
    php_flag engine off
</IfModule>
<IfModule mod_php8.c>
    php_flag engine off
</IfModule>

RemoveHandler .php .phtml .php3 .php4 .php5 .php7 .php8 .phar .pht .phps .cgi .pl .py .sh
RemoveType .php .phtml .php3 .php4 .php5 .php7 .php8 .phar .pht .phps

<FilesMatch "(?i)\.(php\d?|phtml|phar|pht|phps|cgi|pl|py|sh|htaccess|htpasswd|ini)$">
    Require all denied
</FilesMatch>

<IfModule mod_headers.c>
    Header set X-Content-Type-Options "nosniff"
    <FilesMatch "(?i)\.svg$">
        Header set Content-Security-Policy "default-src 'none'; style-src 'unsafe-inline'; sandbox"
    </FilesMatch>
</IfModule>
HTACCESS;

    public static function path(): string
    {
        return public_path('uploads/.htaccess');
    }

    /** ok, missing or changed. */
    public static function status(): string
    {
        if (! is_file(self::path())) {
            return 'missing';
        }

        return self::normalize((string) file_get_contents(self::path())) === self::normalize(self::RULES) ? 'ok' : 'changed';
    }

    public static function protect(): bool
    {
        try {
            if (! is_dir(dirname(self::path()))) {
                mkdir(dirname(self::path()), 0755, true);
            }

            return self::status() === 'ok' || file_put_contents(self::path(), self::RULES."\n") !== false;
        } catch (Throwable) {
            return false;
        }
    }

    private static function normalize(string $rules): string
    {
        return trim(str_replace("\r\n", "\n", $rules));
    }
}
