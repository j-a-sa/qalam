<?php

namespace QalamSocialShare\Auto\Channels;

use Closure;
use GuzzleHttp\Exception\ConnectException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use QalamSocialShare\Auto\Message;
use QalamSocialShare\Auto\Outcome;
use QalamSocialShare\Auto\ShareException;
use QalamSocialShare\Auto\Text;
use QalamSocialShare\Models\Account;
use QalamSocialShare\Networks;
use Throwable;

/**
 * One network the site can post to. Every channel talks only to its own fixed hosts (or, for the two
 * with an address typed by the admin, to an address SafeHost has vetted), with short timeouts and
 * without following redirects.
 */
abstract class Channel
{
    abstract public function key(): string;

    /** The most the network accepts, in the unit length() counts. */
    abstract public function limit(): int;

    /**
     * The fields of the connection form.
     *
     * @return array<string, array{secret?: bool, required?: bool}>
     */
    abstract public function fields(): array;

    /** Checks what the admin typed and puts it on the account (not saved yet). */
    abstract public function configure(Account $account, array $input): void;

    abstract public function send(Account $account, Message $message): Outcome;

    public function label(): string
    {
        return Networks::ALL[$this->key()]['name'] ?? ucfirst($this->key());
    }

    public function length(string $text): int
    {
        return Text::characters($text);
    }

    public function template(): string
    {
        return "{title}\n\n{excerpt}\n\n{link}\n\n{hashtags}";
    }

    /** Whether connecting sends the admin to the network to sign in. */
    public function oauth(): bool
    {
        return false;
    }

    protected function http(): PendingRequest
    {
        return Http::withHeaders(['User-Agent' => 'Qalam-Social-Share'])->acceptJson()->connectTimeout(5)->timeout(15)->withoutRedirecting();
    }

    /** Whether the network drops a repeat of the same share itself, so a request with a lost answer may be sent again. */
    public function idempotent(): bool
    {
        return false;
    }

    /**
     * Runs a request. The error text never has an address in it. Only a connection that was never made
     * is retried: once the request may have left, the post may exist, so a lost answer is a final
     * "unconfirmed" failure unless the request is repeatable (it creates nothing, or the network
     * drops repeats itself).
     */
    protected function call(Closure $request, bool $repeatable = false): Response
    {
        try {
            return $request();
        } catch (ShareException $e) {
            throw $e;
        } catch (Throwable $e) {
            if ($repeatable || $this->idempotent() || self::neverConnected($e)) {
                throw ShareException::retry($this->t('errors.unreachable', ['network' => $this->label()]));
            }

            throw ShareException::permanent($this->t('errors.unconfirmed'));
        }
    }

    /** True when the request failed while resolving, connecting or negotiating TLS, before anything was sent. */
    public static function neverConnected(Throwable $e): bool
    {
        for ($error = $e; $error !== null; $error = $error->getPrevious()) {
            if ($error instanceof ConnectException) {
                return true;
            }
        }

        return false;
    }

    protected function failure(Response $response, mixed $detail = null): ShareException
    {
        $status = $response->status();
        $detail = Text::plain($detail);
        $reason = 'HTTP '.$status.($detail !== '' ? ': '.$detail : '');

        if ($status === 401) {
            return ShareException::reconnect($this->t('errors.rejected', ['network' => $this->label(), 'reason' => $reason]));
        }

        if ($status === 429 || $status >= 500) {
            $after = (int) $response->header('Retry-After');

            return ShareException::retry($reason, $after > 0 ? min($after, 86400) : null);
        }

        return ShareException::permanent($reason);
    }

    protected function invalid(string $field): ShareException
    {
        return ShareException::permanent($this->t('errors.invalid_'.$field));
    }

    protected function t(string $key, array $replace = []): string
    {
        return (string) __('qalam-social-share::auto.'.$key, $replace);
    }
}
