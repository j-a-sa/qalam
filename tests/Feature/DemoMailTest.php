<?php

use App\Demo\DemoGuard;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Email;

beforeEach(function () {
    config(['mail.default' => 'array']);
});

function sentMessages(): int
{
    return app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()->count();
}

function sendTo(array $to, array $bcc = []): void
{
    Mail::raw('test', function ($m) use ($to, $bcc) {
        $m->to($to)->subject('test');
        foreach ($bcc as $address) {
            $m->bcc($address);
        }
    });
}

it('only lets demo mail go to the demo mail domain', function () {
    config(['qalam.demo.enabled' => true, 'qalam.demo.mail_domain' => 'qalamcms.com']);
    DemoGuard::register();

    sendTo(['info@qalamcms.com']);
    expect(sentMessages())->toBe(1);

    sendTo(['someone@gmail.com']);
    sendTo(['info@qalamcms.com', 'someone@gmail.com']);
    sendTo(['info@qalamcms.com'], bcc: ['hidden@example.com']);
    sendTo(['info@evil-qalamcms.com']);

    expect(sentMessages())->toBe(1);
});

it('sends mail normally outside demo mode', function () {
    config(['qalam.demo.enabled' => false]);
    DemoGuard::register();

    sendTo(['someone@gmail.com']);

    expect(sentMessages())->toBe(1);
});

it('decides per recipient, case-insensitively, and refuses an empty domain', function () {
    $mail = fn (string ...$to) => (new Email)->to(...$to);

    config(['qalam.demo.mail_domain' => 'QalamCMS.com']);
    expect(DemoGuard::allowsMail($mail('Info@QALAMCMS.com')))->toBeTrue()
        ->and(DemoGuard::allowsMail($mail('a@qalamcms.com.evil.net')))->toBeFalse()
        ->and(DemoGuard::allowsMail(new Email))->toBeFalse();

    config(['qalam.demo.mail_domain' => '']);
    expect(DemoGuard::allowsMail($mail('info@qalamcms.com')))->toBeFalse();
});
