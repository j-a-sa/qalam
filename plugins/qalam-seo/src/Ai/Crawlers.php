<?php

namespace QalamSeo\Ai;

final class Crawlers
{
    public const SEARCH = ['OAI-SearchBot', 'ChatGPT-User', 'PerplexityBot', 'Perplexity-User', 'Claude-SearchBot', 'Claude-User', 'DuckAssistBot'];

    public const TRAINING = ['GPTBot', 'ClaudeBot', 'Google-Extended', 'Applebot-Extended', 'CCBot', 'Meta-ExternalAgent', 'Bytespider', 'Amazonbot', 'cohere-training-data-crawler'];

    public static function robots(array $lines, bool $indexing, bool $search, bool $training): array
    {
        if (! $indexing) {
            return $lines;
        }

        $extra = [];

        foreach ([[self::SEARCH, $search], [self::TRAINING, $training]] as [$agents, $allowed]) {
            if (! $allowed) {
                $extra[] = '';

                foreach ($agents as $agent) {
                    $extra[] = 'User-agent: '.$agent;
                }

                $extra[] = 'Disallow: /';
            }
        }

        if ($extra === []) {
            return $lines;
        }

        $sitemap = array_values(array_filter($lines, fn ($l) => str_starts_with($l, 'Sitemap:')));
        $rest = array_values(array_filter($lines, fn ($l) => ! str_starts_with($l, 'Sitemap:')));

        while ($rest !== [] && end($rest) === '') {
            array_pop($rest);
        }

        return array_merge($rest, $extra, $sitemap !== [] ? array_merge([''], $sitemap) : []);
    }
}
