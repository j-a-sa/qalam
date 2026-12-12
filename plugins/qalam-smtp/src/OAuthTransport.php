<?php

namespace QalamSmtp;

use QalamSmtp\Models\OAuthAccount;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\Smtp\Auth\XOAuth2Authenticator;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\RawMessage;
use Throwable;

/**
 * SMTP with STARTTLS and XOAUTH2 only: the password is a current access token, fetched before every send so a
 * long-running worker never authenticates with an expired one.
 */
final class OAuthTransport extends EsmtpTransport
{
    public const NAME = 'qalam-oauth';

    public static function make(): self
    {
        $account = OAuthAccount::current();
        $provider = OAuth::provider($account?->provider) ?? OAuth::provider('google');

        $transport = new self($provider['host'], OAuth::PORT, false, null, null, null, [new XOAuth2Authenticator]);
        $transport->setRequireTls(true);
        $transport->setUsername((string) $account?->email);

        return $transport;
    }

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        try {
            $account = OAuthAccount::current();
            $token = OAuth::accessToken($account);

            if ($token !== $this->getPassword() || $account->email !== $this->getUsername()) {
                $this->stop();
                $this->setUsername($account->email);
                $this->setPassword($token);
            }

            return parent::send($message, $envelope);
        } catch (Throwable $e) {
            Plugin::failed($message, $e->getMessage());

            throw $e;
        }
    }
}
