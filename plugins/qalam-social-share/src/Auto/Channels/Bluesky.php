<?php

namespace QalamSocialShare\Auto\Channels;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use QalamSocialShare\Auto\Message;
use QalamSocialShare\Auto\Outcome;
use QalamSocialShare\Auto\ShareException;
use QalamSocialShare\Auto\Text;
use QalamSocialShare\Models\Account;
use Throwable;

/**
 * A Bluesky account on bsky.social with an app password: createSession, then createRecord with an
 * app.bsky.feed.post. Links and hashtags need "facets" (byte ranges) to be clickable, the link is
 * shown shortened, and the post carries a link card with the featured image as its thumbnail.
 */
final class Bluesky extends Channel
{
    private const HOST = 'https://bsky.social';

    private const THUMB_BYTES = 950000;

    private const LINK_DISPLAY = 32;

    public function key(): string
    {
        return 'bluesky';
    }

    public function label(): string
    {
        return 'Bluesky';
    }

    public function limit(): int
    {
        return 300;
    }

    public function length(string $text): int
    {
        return Text::graphemes($this->rich($text)['text']);
    }

    public function fields(): array
    {
        return ['handle' => ['required' => true], 'password' => ['secret' => true, 'required' => true]];
    }

    public function configure(Account $account, array $input): void
    {
        $handle = strtolower(ltrim(trim((string) ($input['handle'] ?? '')), '@'));
        $password = trim((string) ($input['password'] ?? ''));

        if (strlen($handle) > 253 || ! preg_match('/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]([a-z0-9-]{0,61}[a-z0-9])?$/', $handle)) {
            throw $this->invalid('handle');
        }

        if ($password !== '' && ! preg_match('/^[a-z0-9]{4}(-[a-z0-9]{4}){3}$/', $password)) {
            throw $this->invalid('app_password');
        }

        $account->putSecrets(['password' => $password !== '' ? $password : null]);
        $account->settings = ['handle' => $handle];
        $account->name = '@'.$handle;
    }

    public function send(Account $account, Message $message): Outcome
    {
        $session = $this->session($account);
        $response = $this->create($session, $message);

        if ($response->status() === 401 || ($response->status() === 400 && $response->json('error') === 'ExpiredToken')) {
            Cache::forget($this->cacheKey($account));
            $session = $this->session($account);
            $response = $this->create($session, $message);
        }

        $uri = $response->json('uri');

        if (! $response->successful() || ! is_string($uri)) {
            throw $this->failure($response, $response->json('message') ?? $response->json('error'));
        }

        $key = preg_match('~^at://[^/]+/app\.bsky\.feed\.post/([A-Za-z0-9._\~:-]{1,512})$~', $uri, $m) ? $m[1] : null;

        return new Outcome(mb_substr($uri, 0, 190), $key !== null ? 'https://bsky.app/profile/'.$session['handle'].'/post/'.$key : null);
    }

    /**
     * The text as Bluesky shows it, with the byte ranges that make links and hashtags clickable.
     *
     * @return array{text: string, facets: list<array>}
     */
    public function rich(string $text): array
    {
        $out = '';
        $position = 0;
        $facets = [];

        preg_match_all(Text::URL, $text, $matches, PREG_OFFSET_CAPTURE);

        foreach ($matches[0] as [$url, $offset]) {
            $out .= substr($text, $position, $offset - $position);
            $start = strlen($out);
            $out .= self::display($url);
            $facets[] = ['index' => ['byteStart' => $start, 'byteEnd' => strlen($out)], 'features' => [['$type' => 'app.bsky.richtext.facet#link', 'uri' => $url]]];
            $position = $offset + strlen($url);
        }

        $out .= substr($text, $position);

        preg_match_all('/(?<![\p{L}\p{M}\p{N}_#])#([\p{L}\p{M}\p{N}_]{1,64})/u', $out, $tags, PREG_OFFSET_CAPTURE);

        foreach ($tags[0] as $i => [$tag, $offset]) {
            $facets[] = ['index' => ['byteStart' => $offset, 'byteEnd' => $offset + strlen($tag)], 'features' => [['$type' => 'app.bsky.richtext.facet#tag', 'tag' => $tags[1][$i][0]]]];
        }

        return ['text' => $out, 'facets' => $facets];
    }

    /** A link as readers see it: no scheme, readable Arabic, cut short. The facet still carries the full address. */
    public static function display(string $url): string
    {
        $parts = parse_url($url);
        $path = rawurldecode((string) ($parts['path'] ?? ''));
        $shown = (string) ($parts['host'] ?? '').(mb_check_encoding($path, 'UTF-8') ? rtrim($path, '/') : '');
        $shown = preg_replace('/[\s#]+/u', '-', $shown) ?? $shown;

        return mb_strlen($shown) > self::LINK_DISPLAY ? mb_substr($shown, 0, self::LINK_DISPLAY - 1).'…' : $shown;
    }

    /** @param  array{did: string, jwt: string, handle: string}  $session */
    private function create(array $session, Message $message): Response
    {
        $rich = $this->rich($message->text);
        $card = array_filter([
            'uri' => $message->link,
            'title' => Text::cut($message->title, 300),
            'description' => Text::cut($message->excerpt, 300),
            'thumb' => $message->test ? null : $this->thumb($session, $message),
        ], fn ($value) => $value !== null);

        $record = [
            '$type' => 'app.bsky.feed.post',
            'text' => $rich['text'],
            'createdAt' => now()->utc()->format('Y-m-d\TH:i:s.v\Z'),
            'langs' => [preg_match('/^[a-z]{2,3}$/', $message->locale) ? $message->locale : 'ar'],
            'embed' => ['$type' => 'app.bsky.embed.external', 'external' => $card],
        ];

        if ($rich['facets'] !== []) {
            $record['facets'] = $rich['facets'];
        }

        return $this->call(fn () => $this->http()->withToken($session['jwt'])->asJson()->post(self::HOST.'/xrpc/com.atproto.repo.createRecord', [
            'repo' => $session['did'],
            'collection' => 'app.bsky.feed.post',
            'record' => $record,
        ]));
    }

    /** Uploads the featured image for the link card. A failure only means a card without a picture. */
    private function thumb(array $session, Message $message): ?array
    {
        $media = $message->image;

        if (! $media) {
            return null;
        }

        try {
            $disk = Storage::disk($media->disk);
            $path = $media->variants['medium']['path'] ?? $media->variants['large']['path'] ?? $media->path;

            if (! is_string($path) || ! $disk->exists($path) || $disk->size($path) > self::THUMB_BYTES) {
                return null;
            }

            $mime = (string) $disk->mimeType($path);

            if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                return null;
            }

            $response = $this->http()->withToken($session['jwt'])->withBody((string) $disk->get($path), $mime)->post(self::HOST.'/xrpc/com.atproto.repo.uploadBlob');
            $blob = $response->json('blob');

            return $response->successful() && is_array($blob) ? $blob : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array{did: string, jwt: string, handle: string} */
    private function session(Account $account): array
    {
        $cached = Cache::get($this->cacheKey($account));

        if (is_string($cached)) {
            try {
                $session = json_decode(Crypt::decryptString($cached), true);

                if (is_array($session) && isset($session['did'], $session['jwt'], $session['handle'])) {
                    return $session;
                }
            } catch (Throwable) {
                Cache::forget($this->cacheKey($account));
            }
        }

        $handle = (string) $account->option('handle');
        $password = $account->secret('password');

        if ($handle === '' || $password === '') {
            throw ShareException::reconnect($this->t('errors.incomplete', ['network' => $this->label()]));
        }

        $response = $this->call(fn () => $this->http()->asJson()->post(self::HOST.'/xrpc/com.atproto.server.createSession', ['identifier' => $handle, 'password' => $password]), true);
        $did = $response->json('did');
        $jwt = $response->json('accessJwt');

        if (! $response->successful() || ! is_string($did) || ! is_string($jwt) || ! preg_match('/^did:[a-z]+:[A-Za-z0-9._:%-]{1,200}$/', $did)) {
            throw $response->status() === 400 && $response->json('error') === 'AuthenticationRequired'
                ? ShareException::reconnect($this->t('errors.rejected', ['network' => $this->label(), 'reason' => Text::plain($response->json('message'))]))
                : $this->failure($response, $response->json('message') ?? $response->json('error'));
        }

        $session = ['did' => $did, 'jwt' => $jwt, 'handle' => $handle];
        Cache::put($this->cacheKey($account), Crypt::encryptString((string) json_encode($session)), 1800);

        return $session;
    }

    private function cacheKey(Account $account): string
    {
        return 'qalam-social-share.bluesky.'.$account->id.'.'.($account->connected_at?->timestamp ?? 0);
    }
}
