<?php

namespace QalamSocialShare\Auto;

use App\Models\Media;

/** What a channel sends: the text already fitted to its limit, plus the pieces for cards and payloads. */
final class Message
{
    /**
     * @param  list<string>  $hashtags
     */
    public function __construct(
        public readonly string $text,
        public readonly string $link,
        public readonly string $title,
        public readonly string $excerpt,
        public readonly array $hashtags,
        public readonly string $site,
        public readonly string $locale,
        public readonly ?Media $image = null,
        public readonly ?int $postId = null,
        public readonly string $type = 'post',
        public readonly ?string $publishedAt = null,
        public readonly string $delivery = '',
        public readonly bool $test = false,
    ) {}

    public function imageUrl(): ?string
    {
        if (! $this->image) {
            return null;
        }

        $url = $this->image->url(isset($this->image->variants['large']) ? 'large' : null);

        return preg_match('~^https?://~i', $url) ? $url : url($url);
    }
}
