<?php

// The live check ran on LiteSpeed (2026-11-26): requests for /public/... reach public/.htaccess directly,
// so the redirect must live there, guarded so installs whose web root is public/ are left alone.
it('sends /public addresses to the real ones when the whole Qalam folder is the web root', function () {
    $rules = file_get_contents(base_path('public/.htaccess'));

    $guard = strpos($rules, 'RewriteCond %{DOCUMENT_ROOT}/public/index.php -f');
    $redirect = strpos($rules, 'RewriteRule ^ /%1 [R=301,L,NE]');
    $front = strpos($rules, 'RewriteRule ^ index.php [L]');

    expect($guard)->not->toBeFalse()
        ->and($rules)->toContain('RewriteCond %{THE_REQUEST} \s/+public(?:/+([^\s?]*))?[\s?] [NC]')
        ->and($redirect)->toBeGreaterThan($guard)
        ->and($front)->toBeGreaterThan($redirect);

    // The same pattern as a PHP regex, checked against browser request lines.
    $pattern = '#\s/+public(?:/+([^\s?]*))?[\s?]#i';
    foreach (['GET /public/ HTTP/1.1' => '', 'GET /public/en?x=1 HTTP/1.1' => 'en', 'GET /PUBLIC/%D9%85 HTTP/2' => '%D9%85', 'GET /public HTTP/1.1' => ''] as $line => $target) {
        expect(preg_match($pattern, $line, $hit))->toBe(1)->and($hit[1] ?? '')->toBe($target);
    }
    foreach (['GET /publicity HTTP/1.1', 'GET /en/public HTTP/1.1', 'GET / HTTP/1.1'] as $line) {
        expect(preg_match($pattern, $line))->toBe(0);
    }
});

it('passes .well-known through as static files before the dot-file block', function () {
    $rules = file_get_contents(base_path('.htaccess'));

    $static = strpos($rules, 'RewriteRule ^\.well-known/ - [L]');
    $dotfiles = strpos($rules, 'RewriteRule (^|/)\. - [F,L]');

    expect($static)->not->toBeFalse()
        ->and($dotfiles)->toBeGreaterThan($static)
        ->and($rules)->not->toContain('qalam-registration');
});
