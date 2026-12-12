<?php

use App\Branding\Signature;

it('marks every page as Qalam for site scanners, without the version in headers', function () {
    $response = $this->get('/')->assertOk();

    expect($response->getContent())->toContain('<meta name="generator" content="Qalam '.config('qalam.version').'">')
        ->and($response->headers->get('X-Powered-By'))->toBe('Qalam')
        ->and(config('session.cookie'))->toBe('qalam_session');
});

it('keeps the Qalam signature by default, following the badge switch', function () {
    expect(qalam_whitelabel_enabled())->toBeFalse()
        ->and(app(Signature::class)->enabled())->toBeTrue()
        ->and(app(Signature::class)->meta())->toContain('name="generator"');
});
