<?php

declare(strict_types=1);

namespace App\Branding;

/**
 * Tells browsers and site scanners (Wappalyzer and others) that a site runs Qalam: a generator meta
 * tag with the version and an "X-Powered-By: Qalam" header (no version), following the same switch
 * as the footer badge (qalam_whitelabel_enabled()). The qalam_session cookie name never changes.
 */
class Signature
{
    public const COOKIE = 'qalam_session';

    private ?bool $enabled = null;

    public function enabled(): bool
    {
        return $this->enabled ??= ! qalam_whitelabel_enabled();
    }

    public function meta(): string
    {
        return $this->enabled() ? '<meta name="generator" content="Qalam '.e((string) config('qalam.version')).'">' : '';
    }
}
