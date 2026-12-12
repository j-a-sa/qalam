<?php

namespace QalamSocialShare\Auto\Channels;

use QalamSocialShare\Auto\Message;
use QalamSocialShare\Auto\Outcome;
use QalamSocialShare\Auto\SafeHost;
use QalamSocialShare\Auto\ShareException;
use QalamSocialShare\Auto\Text;
use QalamSocialShare\Models\Account;

/**
 * A Mastodon account: POST /api/v1/statuses on the server the admin names, with an access token that
 * has the write:statuses scope. The server address is vetted and pinned (SafeHost) on every request,
 * and the Idempotency-Key keeps a retry after a lost answer from posting twice.
 */
final class Mastodon extends Channel
{
    public const LINK_LENGTH = 23;

    public function key(): string
    {
        return 'mastodon';
    }

    public function label(): string
    {
        return 'Mastodon';
    }

    public function limit(): int
    {
        return 500;
    }

    public function length(string $text): int
    {
        return Text::withFixedLinks($text, self::LINK_LENGTH);
    }

    public function idempotent(): bool
    {
        return true;
    }

    public function fields(): array
    {
        return ['instance' => ['required' => true], 'token' => ['secret' => true, 'required' => true]];
    }

    public function configure(Account $account, array $input): void
    {
        $instance = self::origin((string) ($input['instance'] ?? ''));
        $token = trim((string) ($input['token'] ?? ''));

        if ($instance === null) {
            throw $this->invalid('instance');
        }

        if (! SafeHost::allowed($instance)) {
            throw ShareException::permanent($this->t('errors.address_blocked'));
        }

        if ($token !== '' && ! preg_match('/^[A-Za-z0-9_\-.~+\/=]{16,500}$/', $token)) {
            throw $this->invalid('token');
        }

        $account->putSecrets(['token' => $token !== '' ? $token : null]);
        $account->settings = ['instance' => $instance];
        $account->name = (string) parse_url($instance, PHP_URL_HOST);
    }

    /** "mastodon.social" or a full address, reduced to https://host[:port]. */
    public static function origin(string $value): ?string
    {
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        if (! preg_match('~^[a-z][a-z0-9+.\-]*://~i', $value)) {
            $value = 'https://'.$value;
        }

        $parts = parse_url($value);

        if (! is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        $host = strtolower((string) $parts['host']);

        if (! preg_match('/^(\[[0-9a-f:.]+\]|[a-z0-9]([a-z0-9\-.]{0,251}[a-z0-9])?)$/', $host)) {
            return null;
        }

        if (isset($parts['port']) && (int) $parts['port'] !== 443) {
            return null;
        }

        return 'https://'.$host;
    }

    public function send(Account $account, Message $message): Outcome
    {
        $instance = self::origin((string) $account->option('instance'));
        $token = $account->secret('token');

        if ($instance === null || $token === '') {
            throw ShareException::reconnect($this->t('errors.incomplete', ['network' => $this->label()]));
        }

        $target = SafeHost::target($instance.'/');

        if ($target === null || ! function_exists('curl_exec')) {
            throw ShareException::permanent($this->t('errors.address_blocked'));
        }

        $response = $this->call(fn () => $this->http()
            ->withOptions(SafeHost::pin($target))
            ->withToken($token)
            ->withHeaders(['Idempotency-Key' => hash('sha256', 'qalam|'.$message->delivery)])
            ->asJson()
            ->post($target['url'].'api/v1/statuses', array_filter([
                'status' => $message->text,
                'visibility' => 'public',
                'language' => preg_match('/^[a-z]{2,3}$/', $message->locale) ? $message->locale : null,
            ])));

        if (! $response->successful()) {
            throw $this->failure($response, $response->json('error'));
        }

        $id = $response->json('id');
        $url = $response->json('url');

        return new Outcome(is_scalar($id) ? (string) $id : null, is_string($url) ? $url : null);
    }
}
