<?php

declare(strict_types=1);

namespace App\Core\Content;

/**
 * The groups the editor's block picker is sorted into. An editor block names its group with a static
 * category() method that returns one of these keys; a block without one is listed under "Other".
 */
final class BlockCategory
{
    public const LAYOUT = 'layout';

    public const MARKETING = 'marketing';

    public const SOCIAL_PROOF = 'social_proof';

    public const MEDIA = 'media';

    public const DYNAMIC = 'dynamic';

    public const FORMS = 'forms';

    public const COMMERCE = 'commerce';

    public const OTHER = 'other';

    public const ORDER = [
        self::LAYOUT,
        self::MARKETING,
        self::SOCIAL_PROOF,
        self::MEDIA,
        self::DYNAMIC,
        self::FORMS,
        self::COMMERCE,
        self::OTHER,
    ];

    public static function of(mixed $block): string
    {
        $category = is_string($block) && method_exists($block, 'category') ? $block::category() : null;

        return is_string($category) && in_array($category, self::ORDER, true) ? $category : self::OTHER;
    }

    public static function label(string $category): string
    {
        return __('blocks.categories.'.(in_array($category, self::ORDER, true) ? $category : self::OTHER));
    }
}
