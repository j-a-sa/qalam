<?php

use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use QalamCache\Config;
use QalamCache\Optimizer;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-cache'))->toBe([]);
});

it('minifies HTML and inline CSS, keeps pre, textarea and scripts, and defers external scripts', function () {
    $html = "<html>\n  <head>\n    <!-- note -->\n    <style>\n  body { color: red ; }\n  /* x */ p , a { margin: 0 }\n  .crumb li + li:before { content: \" / \" }\n</style>\n"
        ."    <script src=\"/a.js\"></script><script src=\"/b.js\" async></script><script type=\"module\" src=\"/m.js\"></script>\n"
        ."    <script>\n  var x  =  1;\n</script>\n  </head>\n  <body>\n    <pre>  keep\n   this  </pre>\n    <textarea>  a\n b </textarea>\n    <p>a   <b>b</b>   c</p>\n  </body>\n</html>";

    $out = Optimizer::html($html, ['minify_html' => true, 'minify_css' => true, 'defer_js' => true]);

    expect($out)->not->toContain('<!-- note -->')
        ->toContain('<style>body{color: red}p,a{margin: 0}.crumb li + li:before{content: " / "}</style>')
        ->toContain('<script src="/a.js">')
        ->toContain('<script src="/b.js" async>')
        ->toContain('<script type="module" src="/m.js">')
        ->toContain("<script>\n  var x  =  1;\n</script>")
        ->toContain("<pre>  keep\n   this  </pre>")
        ->toContain("<textarea>  a\n b </textarea>")
        ->toContain('<p>a <b>b</b> c</p>');

    expect(Optimizer::html($html, ['minify_html' => false, 'minify_css' => false, 'defer_js' => false]))->toBe($html);

    $noInline = '<html><head><script src="/a.js"></script><script type="application/ld+json">{"a":1}</script></head><body></body></html>';
    expect(Optimizer::html($noInline, ['minify_html' => false, 'minify_css' => false, 'defer_js' => true]))->toContain('<script defer src="/a.js">');
    expect(Optimizer::html("<p>\xA0\xA0bad utf8</p>", ['minify_html' => true, 'minify_css' => false, 'defer_js' => false]))->not->toBe('');
});

it('runs on theme pages only when switched on', function () {
    $this->get('/')->assertOk()->assertSee("\n", false);
    $plain = $this->get('/')->getContent();

    Config::save(['minify_html' => true]);
    $small = $this->get('/?v=2')->getContent();

    expect(strlen($small))->toBeLessThan(strlen($plain))
        ->and($small)->toContain('</html>');
});
