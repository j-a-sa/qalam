<?php

use App\Core\Arabic\ArabicText;
use App\Core\Business\VatCalculator;
use App\Core\Documents\Csv;
use App\Core\Documents\Text;
use App\Core\Security\AntiBot;
use App\Core\Security\Secrets;
use App\Core\Security\Turnstile;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

it('accepts a form token only after the minimum time and before it expires', function () {
    $token = AntiBot::token();

    expect(AntiBot::timely($token, 3))->toBeFalse();

    $this->travel(5)->seconds();
    expect(AntiBot::timely($token, 3))->toBeTrue()
        ->and(AntiBot::timely('forged', 0))->toBeFalse()
        ->and(AntiBot::timely(null, 0))->toBeFalse()
        ->and(AntiBot::passes(Request::create('/', 'POST', ['_t' => $token]), 3))->toBeTrue()
        ->and(AntiBot::passes(Request::create('/', 'POST', ['_t' => $token, '_website' => 'x']), 3))->toBeFalse();

    $this->travel(7)->hours();
    expect(AntiBot::timely($token, 3))->toBeFalse();
});

it('encrypts secrets once and reads plain, encrypted and broken values', function () {
    $encrypted = Secrets::encrypt('hidden');

    expect(Secrets::isEncrypted($encrypted))->toBeTrue()
        ->and(Secrets::decrypt($encrypted))->toBe('hidden')
        ->and(Secrets::decrypt('plain'))->toBe('plain')
        ->and(Secrets::decrypt('enc:broken'))->toBeNull()
        ->and(Secrets::encryptOnce($encrypted))->toBe($encrypted)
        ->and(Secrets::encryptOnce(''))->toBe('')
        ->and(Crypt::decryptString(substr((string) Secrets::encryptOnce('plain'), 4)))->toBe('plain');
});

it('verifies Turnstile tokens with Cloudflare and fails closed', function () {
    Http::fake(['challenges.cloudflare.com/*' => Http::sequence()->push(['success' => true])->push(['success' => false])->push('oops', 500)]);

    expect(Turnstile::verify('secret', 'token', '1.2.3.4'))->toBeTrue()
        ->and(Turnstile::verify('secret', 'token', null))->toBeFalse()
        ->and(Turnstile::verify('secret', 'token', null))->toBeFalse()
        ->and(Turnstile::verify('', 'token', null))->toBeFalse()
        ->and(Turnstile::verify('secret', '', null))->toBeFalse();

    Http::assertSent(fn (ClientRequest $request) => $request['secret'] === 'secret' && $request['response'] === 'token' && $request['remoteip'] === '1.2.3.4');
    Http::assertSentCount(3);
});

it('keeps spreadsheet formulas out of CSV exports', function () {
    expect(Csv::row(['=SUM(A1)', '+1', '-2', '@x', "\tx", 'سارة', 12, null]))->toBe(["'=SUM(A1)", "'+1", "'-2", "'@x", "'\tx", 'سارة', 12, null]);
});

it('reads Arabic and Persian digits as Latin ones', function () {
    expect(ArabicText::toLatinDigits('٠٥٥١٢٣٤٥٦٧ و ۱۲۳'))->toBe('0551234567 و 123')
        ->and(Text::digits('+٩٦٦ ٥٥ ١٢٣'))->toBe('96655123')
        ->and(VatCalculator::halalas('١٢٫٥٠'))->toBe(1250)
        ->and(VatCalculator::quantity('٢'))->toBe(2.0);
});
