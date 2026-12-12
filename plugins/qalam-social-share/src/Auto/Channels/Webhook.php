<?php

namespace QalamSocialShare\Auto\Channels;

use QalamSocialShare\Auto\Message;
use QalamSocialShare\Auto\Outcome;
use QalamSocialShare\Auto\SafeHost;
use QalamSocialShare\Auto\ShareException;
use QalamSocialShare\Models\Account;

/**
 * A signed JSON webhook for Zapier, Make, Buffer or the site owner's own code, which then posts to any
 * network. Receivers check X-Qalam-Signature: "sha256=" + HMAC-SHA256 of "{timestamp}.{body}" with the
 * signing secret, and can drop repeats by X-Qalam-Delivery. Only public HTTPS addresses are called.
 */
final class Webhook extends Channel
{
    public function key(): string
    {
        return 'webhook';
    }

    public function label(): string
    {
        return $this->t('networks.webhook');
    }

    public function limit(): int
    {
        return 5000;
    }

    public function fields(): array
    {
        return ['url' => ['required' => true], 'secret' => ['secret' => true, 'required' => true]];
    }

    public function configure(Account $account, array $input): void
    {
        $url = trim((string) ($input['url'] ?? ''));
        $secret = trim((string) ($input['secret'] ?? ''));

        if (mb_strlen($url) > 500 || ! filter_var($url, FILTER_VALIDATE_URL) || ! str_starts_with(strtolower($url), 'https://')) {
            throw $this->invalid('url');
        }

        if (! SafeHost::allowed($url)) {
            throw ShareException::permanent($this->t('errors.address_blocked'));
        }

        if ($secret !== '' && mb_strlen($secret) < 16) {
            throw $this->invalid('secret');
        }

        $account->putSecrets(['secret' => $secret !== '' ? $secret : null]);
        $account->settings = ['url' => $url];
        $account->name = (string) parse_url($url, PHP_URL_HOST);
    }

    public static function sign(string $timestamp, string $body, string $secret): string
    {
        return 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }

    public function send(Account $account, Message $message): Outcome
    {
        $url = (string) $account->option('url');
        $secret = $account->secret('secret');

        if ($url === '' || $secret === '') {
            throw ShareException::reconnect($this->t('errors.incomplete', ['network' => $this->label()]));
        }

        $target = SafeHost::target($url);

        if ($target === null || ! function_exists('curl_exec')) {
            throw ShareException::permanent($this->t('errors.address_blocked'));
        }

        $body = (string) json_encode([
            'event' => $message->test ? 'test' : 'post.shared',
            'sent_at' => now()->toIso8601String(),
            'message' => $message->text,
            'post' => [
                'id' => $message->postId,
                'type' => $message->type,
                'title' => $message->title,
                'excerpt' => $message->excerpt,
                'url' => $message->link,
                'image' => $message->imageUrl(),
                'hashtags' => $message->hashtags,
                'locale' => $message->locale,
                'published_at' => $message->publishedAt,
            ],
            'site' => ['name' => $message->site, 'url' => url('/')],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $timestamp = (string) time();

        $response = $this->call(fn () => $this->http()
            ->withOptions(SafeHost::pin($target))
            ->withHeaders([
                'X-Qalam-Timestamp' => $timestamp,
                'X-Qalam-Signature' => self::sign($timestamp, $body, $secret),
                'X-Qalam-Event' => $message->test ? 'test' : 'post.shared',
                'X-Qalam-Delivery' => hash('sha256', 'qalam|'.$message->delivery),
            ])
            ->withBody($body, 'application/json')
            ->post($target['url']));

        if (! $response->successful()) {
            throw $response->status() === 401 ? ShareException::permanent('HTTP 401') : $this->failure($response);
        }

        return new Outcome;
    }
}
