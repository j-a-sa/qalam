<?php

namespace QalamSmtp;

final class Presets
{
    public static function all(): array
    {
        $domain = preg_replace('/^www\./', '', (string) parse_url((string) config('app.url'), PHP_URL_HOST));

        return [
            'hosting' => ['label' => 'cPanel / '.($domain ?: 'hosting'), 'host' => 'mail.'.($domain ?: 'example.com'), 'port' => 465, 'encryption' => 'ssl'],
            'gmail' => ['label' => 'Gmail / Google Workspace', 'host' => 'smtp.gmail.com', 'port' => 587, 'encryption' => 'tls'],
            'outlook' => ['label' => 'Microsoft 365 / Outlook', 'host' => 'smtp.office365.com', 'port' => 587, 'encryption' => 'tls'],
            'gmail_oauth' => ['label' => 'Gmail / Google Workspace (OAuth)', 'host' => 'smtp.gmail.com', 'port' => OAuth::PORT, 'encryption' => 'tls', 'oauth' => 'google'],
            'outlook_oauth' => ['label' => 'Microsoft 365 / Outlook (OAuth)', 'host' => 'smtp.office365.com', 'port' => OAuth::PORT, 'encryption' => 'tls', 'oauth' => 'microsoft'],
            'zoho' => ['label' => 'Zoho Mail', 'host' => 'smtp.zoho.com', 'port' => 465, 'encryption' => 'ssl'],
            'hostinger' => ['label' => 'Hostinger', 'host' => 'smtp.hostinger.com', 'port' => 465, 'encryption' => 'ssl'],
            'brevo' => ['label' => 'Brevo', 'host' => 'smtp-relay.brevo.com', 'port' => 587, 'encryption' => 'tls'],
            'mailgun' => ['label' => 'Mailgun', 'host' => 'smtp.mailgun.org', 'port' => 587, 'encryption' => 'tls'],
            'sendgrid' => ['label' => 'SendGrid', 'host' => 'smtp.sendgrid.net', 'port' => 587, 'encryption' => 'tls'],
        ];
    }
}
