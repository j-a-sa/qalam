<?php

namespace QalamSeo\Analysis;

use App\Core\Arabic\ArabicText;

/**
 * Focus keyphrase and readability checks for one post, in the spirit of Yoast's: every check is rated
 * good, ok or bad with a short message, and each group gets a 0-100 score. Plain PHP without the
 * database, so whether another post already uses the keyphrase is passed in.
 *
 * Text is matched after Arabic normalisation (tashkeel and tatweel removed, hamza and alef forms, taa
 * marbuta and alef maqsura unified, case folded), and an Arabic keyphrase word also matches with the
 * attached prefixes و ف ب ك ل and the article ال.
 */
final class Analyzer
{
    public const GOOD = 'good';

    public const OK = 'ok';

    public const BAD = 'bad';

    public const NONE = 'none';

    public const TITLE_MIN_PX = 250;

    public const TITLE_MAX_PX = 600;

    public const TITLE_FONT_PX = 20;

    public const DESCRIPTION_MIN_CHARS = 120;

    public const DESCRIPTION_MAX_PX = 920;

    public const DESCRIPTION_FONT_PX = 13;

    public const DENSITY_MIN = 0.5;

    public const DENSITY_MAX = 3.0;

    public const PARAGRAPH_WORDS = 150;

    public const SECTION_WORDS = 300;

    private const BLOCKS = '#<(p|h[1-6]|li|blockquote|td|th|figcaption|pre|dt|dd)\b[^>]*>(.*?)</\1\s*>#is';

    private const NARROW = " iljtfrI.,;:!|'()[]-/";

    /** @var array<string, string> */
    private static array $transitions = [];

    /**
     * @return array{seo: array{score: int, rating: string, checks: list<array{id: string, rating: string, message: string}>}, readability: array{score: int, rating: string, checks: list<array{id: string, rating: string, message: string}>}}
     */
    public function analyze(string $title, string $description, string $slug, string $html, string $keyphrase, string $locale = 'en', bool $keyphraseTaken = false): array
    {
        $doc = self::parse($html);

        return [
            'seo' => self::group($this->seoChecks(trim($title), trim($description), $slug, $doc, $keyphrase, $keyphraseTaken)),
            'readability' => self::group($this->readabilityChecks($doc, strtolower(substr($locale, 0, 2)))),
        ];
    }

    /** The form two keyphrases share when they would match the same text, used to find duplicates. */
    public static function key(string $keyphrase): string
    {
        $words = array_map(
            fn (string $word) => preg_match('/\p{Arabic}/u', $word) ? (string) preg_replace('/^ال(?=\p{L}{3})/u', '', $word) : $word,
            self::tokens(ArabicText::normalize($keyphrase)),
        );

        return mb_substr(implode(' ', $words), 0, 191);
    }

    /** Rough rendered width in pixels (Arial-like widths), as search results measure titles and descriptions. */
    public static function pixelWidth(string $text, int $fontSize): int
    {
        $em = 0.0;

        foreach (mb_str_split($text) as $char) {
            $em += match (true) {
                str_contains(self::NARROW, $char) => 0.25,
                str_contains('mwMW@%', $char) => 0.83,
                strlen($char) === 1 && ctype_upper($char) => 0.67,
                strlen($char) === 1 && ctype_alnum($char) => 0.5,
                preg_match('/\p{Mn}/u', $char) === 1 => 0.0,
                preg_match('/\p{Arabic}/u', $char) === 1 => 0.45,
                default => 0.55,
            };
        }

        return (int) round($em * $fontSize);
    }

    public static function rating(?int $score): string
    {
        return match (true) {
            $score === null => self::NONE,
            $score >= 70 => self::GOOD,
            $score >= 40 => self::OK,
            default => self::BAD,
        };
    }

    /**
     * @return array{blocks: list<array{heading: bool, text: string, norm: string, words: int}>, images: list<string>, words: int}
     */
    public static function parse(string $html): array
    {
        $html = (string) preg_replace('#<(script|style|template)\b[^>]*>.*?</\1\s*>#is', ' ', $html);
        $images = [];

        preg_match_all('#<img\b[^>]*>#i', $html, $tags);

        foreach ($tags[0] as $tag) {
            $images[] = preg_match('#\balt\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))#i', $tag, $alt)
                ? self::text(($alt[1] ?? '').($alt[2] ?? '').($alt[3] ?? ''))
                : '';
        }

        $blocks = [];
        preg_match_all(self::BLOCKS, $html, $matches, PREG_SET_ORDER);

        foreach ($matches as $match) {
            $blocks[] = self::block(str_starts_with(strtolower($match[1]), 'h') && strlen($match[1]) === 2, self::text($match[2]));
        }

        if ($blocks === []) {
            $blocks[] = self::block(false, self::text($html));
        }

        $blocks = array_values(array_filter($blocks, fn (array $block) => $block['words'] > 0));

        return ['blocks' => $blocks, 'images' => $images, 'words' => array_sum(array_column($blocks, 'words'))];
    }

    private function seoChecks(string $title, string $description, string $slug, array $doc, string $keyphrase, bool $taken): array
    {
        $checks = [];
        $matcher = self::matcher($keyphrase);

        if ($matcher === null) {
            $checks[] = self::check('keyphrase', self::BAD, 'missing');
        } else {
            $checks[] = self::check('keyphrase_title', self::found($title, $matcher) ? self::GOOD : self::BAD);
            $checks[] = $description === ''
                ? self::check('keyphrase_description', self::BAD, 'empty')
                : self::check('keyphrase_description', self::found($description, $matcher) ? self::GOOD : self::BAD);
            $checks[] = self::partial('keyphrase_slug', str_replace(['-', '_'], ' ', rawurldecode($slug)), $matcher);

            $intro = collect($doc['blocks'])->first(fn (array $block) => ! $block['heading']);
            $checks[] = $intro === null ? self::check('keyphrase_intro', self::BAD, 'empty') : self::partial('keyphrase_intro', $intro['text'], $matcher);

            $checks[] = $this->density($doc, $matcher);
            $checks[] = $this->subheadingKeyphrase($doc, $matcher);
            $checks[] = $this->imageAlt($doc, $matcher);
            $checks[] = self::check('keyphrase_unique', $taken ? self::BAD : self::GOOD);
        }

        $checks[] = $this->titleLength($title);
        $checks[] = $this->descriptionLength($description);

        return $checks;
    }

    private function density(array $doc, array $matcher): array
    {
        if ($doc['words'] === 0) {
            return self::check('keyphrase_density', self::BAD, 'empty');
        }

        $count = array_sum(array_map(fn (array $block) => preg_match_all($matcher['phrase'], $block['norm']), $doc['blocks']));
        $density = round($count * $matcher['length'] / $doc['words'] * 100, 1);
        $params = ['density' => $density, 'count' => $count, 'min' => self::DENSITY_MIN, 'max' => self::DENSITY_MAX];

        return match (true) {
            $count === 0 => self::check('keyphrase_density', self::BAD, 'none', $params),
            $density > self::DENSITY_MAX => self::check('keyphrase_density', self::BAD, 'high', $params),
            $density < self::DENSITY_MIN => self::check('keyphrase_density', self::OK, 'low', $params),
            default => self::check('keyphrase_density', self::GOOD, null, $params),
        };
    }

    private function subheadingKeyphrase(array $doc, array $matcher): array
    {
        $headings = array_filter($doc['blocks'], fn (array $block) => $block['heading']);

        if ($headings === []) {
            return self::check('keyphrase_subheading', self::OK, 'none');
        }

        foreach ($headings as $heading) {
            if (preg_match($matcher['phrase'], $heading['norm']) || self::allWords($heading['norm'], $matcher)) {
                return self::check('keyphrase_subheading', self::GOOD);
            }
        }

        return self::check('keyphrase_subheading', self::BAD);
    }

    private function imageAlt(array $doc, array $matcher): array
    {
        if ($doc['images'] === []) {
            return self::check('image_alt', self::BAD, 'none');
        }

        foreach ($doc['images'] as $alt) {
            if (self::found($alt, $matcher)) {
                return self::check('image_alt', self::GOOD);
            }
        }

        return self::check('image_alt', self::OK);
    }

    private function titleLength(string $title): array
    {
        if ($title === '') {
            return self::check('title_length', self::BAD, 'empty');
        }

        $params = ['chars' => mb_strlen($title), 'px' => self::pixelWidth($title, self::TITLE_FONT_PX), 'max' => self::TITLE_MAX_PX];

        return match (true) {
            $params['px'] > self::TITLE_MAX_PX => self::check('title_length', self::OK, 'long', $params),
            $params['px'] < self::TITLE_MIN_PX => self::check('title_length', self::OK, 'short', $params),
            default => self::check('title_length', self::GOOD, null, $params),
        };
    }

    private function descriptionLength(string $description): array
    {
        if ($description === '') {
            return self::check('description_length', self::BAD, 'empty');
        }

        $params = ['chars' => mb_strlen($description), 'px' => self::pixelWidth($description, self::DESCRIPTION_FONT_PX), 'max' => self::DESCRIPTION_MAX_PX, 'min' => self::DESCRIPTION_MIN_CHARS];

        return match (true) {
            $params['px'] > self::DESCRIPTION_MAX_PX => self::check('description_length', self::OK, 'long', $params),
            $params['chars'] < self::DESCRIPTION_MIN_CHARS => self::check('description_length', self::OK, 'short', $params),
            default => self::check('description_length', self::GOOD, null, $params),
        };
    }

    private function readabilityChecks(array $doc, string $lang): array
    {
        $sentences = self::sentences($doc);

        if ($doc['words'] === 0 || $sentences === []) {
            return [self::check('text', self::BAD, 'empty')];
        }

        $checks = [
            $this->sentenceLength($sentences, $lang),
            $this->paragraphLength($doc),
            $this->subheadingDistribution($doc),
        ];

        if (isset(Words::TRANSITIONS[$lang])) {
            $checks[] = $this->transitionWords($sentences, $lang);
        }

        if ($lang === 'en') {
            $checks[] = $this->passiveVoice($sentences);
        }

        $checks[] = $this->consecutiveSentences($sentences);

        return $checks;
    }

    private function sentenceLength(array $sentences, string $lang): array
    {
        $limit = $lang === 'ar' ? 25 : 20;
        $percent = self::percent(count(array_filter($sentences, fn (array $s) => $s['words'] > $limit)), count($sentences));
        $params = ['percent' => $percent, 'limit' => $limit];

        return self::check('sentence_length', match (true) {
            $percent <= 25 => self::GOOD,
            $percent <= 30 => self::OK,
            default => self::BAD,
        }, null, $params);
    }

    private function paragraphLength(array $doc): array
    {
        $paragraphs = array_filter($doc['blocks'], fn (array $block) => ! $block['heading']);
        $long = array_filter($paragraphs, fn (array $block) => $block['words'] > self::PARAGRAPH_WORDS);
        $longest = $paragraphs === [] ? 0 : max(array_column($paragraphs, 'words'));
        $params = ['count' => count($long), 'limit' => self::PARAGRAPH_WORDS];

        return match (true) {
            $long === [] => self::check('paragraph_length', self::GOOD, null, $params),
            $longest <= 200 => self::check('paragraph_length', self::OK, null, $params),
            default => self::check('paragraph_length', self::BAD, null, $params),
        };
    }

    private function subheadingDistribution(array $doc): array
    {
        $sections = [0];
        $headings = 0;

        foreach ($doc['blocks'] as $block) {
            if ($block['heading']) {
                $headings++;
                $sections[] = 0;
            } else {
                $sections[count($sections) - 1] += $block['words'];
            }
        }

        $longest = max($sections);
        $params = ['words' => $longest, 'limit' => self::SECTION_WORDS];

        return match (true) {
            $headings === 0 && $doc['words'] <= self::SECTION_WORDS => self::check('subheading_distribution', self::GOOD, 'short', $params),
            $headings === 0 => self::check('subheading_distribution', self::BAD, 'none', $params),
            $longest <= self::SECTION_WORDS => self::check('subheading_distribution', self::GOOD, null, $params),
            $longest <= self::SECTION_WORDS + 50 => self::check('subheading_distribution', self::OK, null, $params),
            default => self::check('subheading_distribution', self::BAD, null, $params),
        };
    }

    private function transitionWords(array $sentences, string $lang): array
    {
        $pattern = self::$transitions[$lang] ??= '/(?<!\S)(?:'.implode('|', array_filter(array_map(
            fn (string $phrase) => self::matcher($phrase)['inner'] ?? null,
            Words::TRANSITIONS[$lang],
        ))).')(?!\S)/u';

        $percent = self::percent(count(array_filter($sentences, fn (array $s) => preg_match($pattern, $s['norm']) === 1)), count($sentences));

        return self::check('transition_words', match (true) {
            $percent >= 30 => self::GOOD,
            $percent >= 20 => self::OK,
            default => self::BAD,
        }, null, ['percent' => $percent]);
    }

    private function passiveVoice(array $sentences): array
    {
        $pattern = '/\b(?:am|is|are|was|were|be|been|being|get|gets|got|gotten|getting)\s+(?:(?:not|never|also|just|already|often|always|\w+ly)\s+)?(?:\w{2,}ed|'.implode('|', Words::PARTICIPLES).')\b/i';
        $percent = self::percent(count(array_filter($sentences, fn (array $s) => preg_match($pattern, $s['text']) === 1)), count($sentences));

        return self::check('passive_voice', match (true) {
            $percent <= 10 => self::GOOD,
            $percent <= 15 => self::OK,
            default => self::BAD,
        }, null, ['percent' => $percent]);
    }

    private function consecutiveSentences(array $sentences): array
    {
        $runs = [];
        $previous = null;
        $length = 0;

        foreach ($sentences as $sentence) {
            $first = self::tokens($sentence['norm'])[0] ?? '';
            $length = $first !== '' && $first === $previous ? $length + 1 : 1;
            $previous = $first;

            if ($length === 3) {
                $runs[] = $first;
            }
        }

        $params = ['count' => count($runs), 'word' => $runs[0] ?? ''];

        return match (true) {
            $runs === [] => self::check('consecutive_sentences', self::GOOD),
            count($runs) === 1 => self::check('consecutive_sentences', self::OK, null, $params),
            default => self::check('consecutive_sentences', self::BAD, null, $params),
        };
    }

    /** Full phrase: good; every word somewhere: ok; otherwise bad. */
    private static function partial(string $id, string $text, array $matcher): array
    {
        $norm = ArabicText::normalize($text);

        return match (true) {
            preg_match($matcher['phrase'], $norm) === 1 => self::check($id, self::GOOD),
            self::allWords($norm, $matcher) => self::check($id, self::OK),
            default => self::check($id, self::BAD),
        };
    }

    private static function found(string $text, array $matcher): bool
    {
        return preg_match($matcher['phrase'], ArabicText::normalize($text)) === 1;
    }

    private static function allWords(string $norm, array $matcher): bool
    {
        foreach ($matcher['words'] as $word) {
            if (preg_match($word, $norm) !== 1) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array{phrase: string, inner: string, words: list<string>, length: int}|null
     */
    private static function matcher(string $phrase): ?array
    {
        $parts = array_map(self::wordPattern(...), self::tokens(ArabicText::normalize($phrase)));

        if ($parts === []) {
            return null;
        }

        $inner = implode(' ', $parts);

        return [
            'phrase' => '/(?<!\S)'.$inner.'(?!\S)/u',
            'inner' => $inner,
            'words' => array_map(fn (string $part) => '/(?<!\S)'.$part.'(?!\S)/u', $parts),
            'length' => count($parts),
        ];
    }

    private static function wordPattern(string $word): string
    {
        if (preg_match('/\p{Arabic}/u', $word)) {
            $stem = (string) preg_replace('/^ال(?=\p{L}{3})/u', '', $word);

            if (mb_strlen($stem) >= 3) {
                return '[وفبكل]{0,2}(?:ال)?'.preg_quote($stem, '/');
            }
        }

        return preg_quote($word, '/');
    }

    /**
     * @return list<array{text: string, norm: string, words: int}>
     */
    private static function sentences(array $doc): array
    {
        $sentences = [];

        foreach ($doc['blocks'] as $block) {
            if ($block['heading']) {
                continue;
            }

            foreach (preg_split('/(?<=[.!?؟…])\s+/u', $block['text'], -1, PREG_SPLIT_NO_EMPTY) as $text) {
                $norm = ArabicText::normalize($text);
                $words = count(self::tokens($norm));

                if ($words > 0) {
                    $sentences[] = ['text' => $text, 'norm' => $norm, 'words' => $words];
                }
            }
        }

        return $sentences;
    }

    private static function block(bool $heading, string $text): array
    {
        $norm = ArabicText::normalize($text);

        return ['heading' => $heading, 'text' => $text, 'norm' => $norm, 'words' => count(self::tokens($norm))];
    }

    private static function text(string $html): string
    {
        $html = (string) preg_replace('#<br\s*/?>|</?(p|div|li|ul|ol|h[1-6]|blockquote|tr|td|th|figure|figcaption|section|article)\b[^>]*>#i', ' ', $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/[\s\x{00A0}\x{200B}-\x{200F}]+/u', ' ', $text));
    }

    /** @return list<string> */
    private static function tokens(string $norm): array
    {
        return $norm === '' ? [] : explode(' ', $norm);
    }

    private static function percent(int $part, int $total): int
    {
        return $total === 0 ? 0 : (int) round($part / $total * 100);
    }

    private static function check(string $id, string $rating, ?string $variant = null, array $params = []): array
    {
        return ['id' => $id, 'rating' => $rating, 'message' => __('qalam-seo::analysis.checks.'.$id.'.'.($variant ?? $rating), $params)];
    }

    private static function group(array $checks): array
    {
        $points = [self::GOOD => 1.0, self::OK => 0.5, self::BAD => 0.0];
        $score = $checks === [] ? 0 : (int) round(array_sum(array_map(fn (array $c) => $points[$c['rating']], $checks)) / count($checks) * 100);

        return ['score' => $score, 'rating' => self::rating($score), 'checks' => $checks];
    }
}
