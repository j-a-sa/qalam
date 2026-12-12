<?php

namespace QalamSocialShare\Auto\Channels;

use Illuminate\Http\Client\Response;
use QalamSocialShare\Auto\Message;
use QalamSocialShare\Auto\Outcome;
use QalamSocialShare\Auto\ShareException;
use QalamSocialShare\Auto\Text;
use QalamSocialShare\Models\Account;

/**
 * A Telegram channel through the site's own bot (Bot API sendPhoto / sendMessage). The bot must be an
 * administrator of the channel. The bot token is part of the request address, so addresses are never
 * logged or shown.
 */
final class Telegram extends Channel
{
    private const HOST = 'https://api.telegram.org';

    private const CAPTION = 1024;

    public function key(): string
    {
        return 'telegram';
    }

    public function limit(): int
    {
        return 4096;
    }

    public function length(string $text): int
    {
        return Text::utf16($text);
    }

    public function fields(): array
    {
        return ['token' => ['secret' => true, 'required' => true], 'chat' => ['required' => true]];
    }

    public function configure(Account $account, array $input): void
    {
        $token = trim((string) ($input['token'] ?? ''));
        $chat = trim((string) ($input['chat'] ?? ''));

        if ($token !== '' && ! preg_match('/^\d{5,15}:[A-Za-z0-9_-]{30,60}$/', $token)) {
            throw $this->invalid('token');
        }

        if (preg_match('~^(?:https?://)?t\.me/([A-Za-z][A-Za-z0-9_]{3,31})/?$~', $chat, $m)) {
            $chat = '@'.$m[1];
        }

        if (! preg_match('/^(@[A-Za-z][A-Za-z0-9_]{3,31}|-?\d{5,20})$/', $chat)) {
            throw $this->invalid('chat');
        }

        $account->putSecrets(['token' => $token !== '' ? $token : null]);
        $account->settings = ['chat' => $chat];
        $account->name = $chat;
    }

    public function send(Account $account, Message $message): Outcome
    {
        $token = $account->secret('token');
        $chat = (string) $account->option('chat');

        if ($token === '' || $chat === '') {
            throw ShareException::reconnect($this->t('errors.incomplete', ['network' => $this->label()]));
        }

        $image = $message->imageUrl();

        if ($image !== null && $this->length($message->text) <= self::CAPTION) {
            $response = $this->post($token, 'sendPhoto', ['chat_id' => $chat, 'photo' => $image, 'caption' => $message->text]);

            if ($response->successful() && $response->json('ok') === true) {
                return $this->outcome($response);
            }

            if ($response->status() !== 400) {
                throw $this->problem($response);
            }
        }

        $response = $this->post($token, 'sendMessage', ['chat_id' => $chat, 'text' => $message->text]);

        if (! $response->successful() || $response->json('ok') !== true) {
            throw $this->problem($response);
        }

        return $this->outcome($response);
    }

    private function post(string $token, string $method, array $payload): Response
    {
        return $this->call(fn () => $this->http()->asJson()->post(self::HOST.'/bot'.$token.'/'.$method, $payload));
    }

    private function problem(Response $response): ShareException
    {
        $detail = $response->json('description');
        $after = (int) $response->json('parameters.retry_after');

        if ($response->status() === 404) {
            return ShareException::reconnect($this->t('errors.rejected', ['network' => $this->label(), 'reason' => 'HTTP 404']));
        }

        if ($response->status() === 429 && $after > 0) {
            return ShareException::retry('HTTP 429: '.Text::plain($detail), min($after, 86400));
        }

        return $this->failure($response, $detail);
    }

    private function outcome(Response $response): Outcome
    {
        $id = $response->json('result.message_id');
        $username = $response->json('result.chat.username');
        $chatId = (string) $response->json('result.chat.id');
        $url = null;

        if (is_int($id) && $id > 0) {
            if (is_string($username) && preg_match('/^[A-Za-z][A-Za-z0-9_]{3,31}$/', $username)) {
                $url = 'https://t.me/'.$username.'/'.$id;
            } elseif (preg_match('/^-100(\d{5,20})$/', $chatId, $m)) {
                $url = 'https://t.me/c/'.$m[1].'/'.$id;
            }
        }

        return new Outcome(is_int($id) ? (string) $id : null, $url);
    }
}
