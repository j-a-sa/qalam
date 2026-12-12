<?php

namespace QalamSocialShare\Auto\Channels;

use Illuminate\Http\Client\Response;
use QalamSocialShare\Auto\Message;
use QalamSocialShare\Auto\Outcome;
use QalamSocialShare\Auto\ShareException;
use QalamSocialShare\Auto\Text;
use QalamSocialShare\Auto\XOAuth;
use QalamSocialShare\Models\Account;

/**
 * The site's own X account, through the owner's own X app: POST /2/tweets with an OAuth 2.0 user
 * token (PKCE, refreshed when it expires). This only posts from the site's account; it is not a way
 * to sign in to the site.
 */
final class X extends Channel
{
    public const API = 'https://api.x.com/2';

    public function key(): string
    {
        return 'x';
    }

    public function limit(): int
    {
        return 280;
    }

    public function length(string $text): int
    {
        return Text::weighted($text);
    }

    public function template(): string
    {
        return "{title}\n\n{link}\n\n{hashtags}";
    }

    public function oauth(): bool
    {
        return true;
    }

    public function fields(): array
    {
        return ['client_id' => ['required' => true], 'client_secret' => ['secret' => true, 'required' => true]];
    }

    public function configure(Account $account, array $input): void
    {
        $id = trim((string) ($input['client_id'] ?? ''));
        $secret = trim((string) ($input['client_secret'] ?? ''));

        if (! preg_match('/^[A-Za-z0-9_\-]{10,200}$/', $id)) {
            throw $this->invalid('client_id');
        }

        if ($secret !== '' && ! preg_match('/^[A-Za-z0-9_\-]{10,300}$/', $secret)) {
            throw $this->invalid('client_secret');
        }
    }

    public function send(Account $account, Message $message): Outcome
    {
        $response = $this->tweet(XOAuth::accessToken($account), $message->text);

        if ($response->status() === 401) {
            $response = $this->tweet(XOAuth::refresh($account), $message->text);
        }

        if ($response->status() === 401) {
            $account->needsReconnect($this->t('errors.revoked', ['network' => $this->label()]));

            throw ShareException::reconnect($this->t('errors.revoked', ['network' => $this->label()]));
        }

        $id = $response->json('data.id');

        if (! $response->successful() || ! is_string($id) || ! preg_match('/^\d{1,30}$/', $id)) {
            throw $this->failure($response, $response->json('detail') ?? $response->json('title') ?? $response->json('errors.0.message'));
        }

        $username = (string) $account->option('username');

        return new Outcome($id, preg_match('/^\w{1,15}$/', $username) ? 'https://x.com/'.$username.'/status/'.$id : 'https://x.com/i/web/status/'.$id);
    }

    private function tweet(string $token, string $text): Response
    {
        return $this->call(fn () => $this->http()->withToken($token)->asJson()->post(self::API.'/tweets', ['text' => $text]));
    }
}
