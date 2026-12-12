<?php

declare(strict_types=1);

namespace App\Marketplace;

use App\Plugins\PluginManager;
use App\Themes\ThemeManager;
use Throwable;

class MarketReporter
{
    public const REASONS = ['security', 'malware', 'broken', 'copyright', 'misleading'];

    public function __construct(
        private readonly PluginManager $plugins,
        private readonly ThemeManager $themes,
    ) {}

    /** The technical details sent with a report, so the admin can see exactly what leaves the site. */
    public function technical(string $type, string $slug): array
    {
        $error = $type === 'plugin' ? ($this->plugins->records()[$slug]->last_error ?? null) : null;

        return array_filter([
            'qalam' => (string) config('qalam.version'),
            'php' => PHP_VERSION,
            'errors' => $error ? [mb_substr((string) $error, 0, 500)] : [],
        ]);
    }

    /** @return string|null null when the report was accepted, otherwise an error code for market.report_errors.* */
    public function send(string $type, string $slug, string $reason, string $details, bool $includeTechnical): ?string
    {
        $version = $type === 'plugin' ? $this->plugins->manifest($slug)?->version() : $this->themes->find($slug)?->version();

        if ($version === null || ! in_array($reason, self::REASONS, true)) {
            return 'invalid';
        }

        $site = MarketClient::siteHash();

        if ($site === null) {
            return 'unreachable';
        }

        try {
            $response = MarketApi::request()
                ->post(MarketApi::url('market/reports'), array_filter([
                    'site' => $site,
                    'item' => $slug,
                    'version' => $version,
                    'reason' => $reason,
                    'details' => mb_substr(trim($details), 0, 2000),
                    'technical' => $includeTechnical ? $this->technical($type, $slug) : null,
                ]));
        } catch (Throwable) {
            return 'unreachable';
        }

        if ($response->successful()) {
            return null;
        }

        $error = (string) $response->json('error');

        return in_array($error, ['not_found', 'already_reported', 'validation'], true) ? $error : 'unreachable';
    }
}
