<?php

use App\Core\Cache\PageCacheServer;

it('only serves anonymous GET requests without unexpected query strings', function (string $method, array $cookies, array $query, bool $expected) {
    expect(PageCacheServer::isCacheable($method, $cookies, $query))->toBe($expected);
})->with([
    ['GET', [], [], true],
    ['HEAD', [], [], true],
    ['GET', [], ['page' => '2'], true],
    ['POST', [], [], false],
    ['GET', ['qalam-session' => 'x'], [], true],
    ['GET', ['qalam_auth' => '1'], [], false],
    ['GET', ['qalam_nocache' => '1'], [], false],
    ['GET', ['remember_web_abc' => 'x'], [], false],
    ['GET', ['XSRF-TOKEN' => 'x'], [], true],
    ['GET', [], ['q' => 'search'], false],
    ['GET', [], ['utm_source' => 'x'], true],
    ['GET', [], ['fbclid' => 'x', 'UTM_Campaign' => 'y', 'page' => '2'], true],
    ['GET', [], ['utm_source' => 'x', 'q' => 'search'], false],
]);

it('keys a campaign visit like the plain address', function () {
    expect(PageCacheServer::key('example.com', '/offers?utm_source=x&fbclid=y'))->toBe(PageCacheServer::key('example.com', '/offers'))
        ->and(PageCacheServer::key('example.com', '/blog?utm_medium=a&page=2'))->toBe(PageCacheServer::key('example.com', '/blog?page=2'))
        ->and(PageCacheServer::untrackedUri('/a?gclid=1&page=3&ttclid=2'))->toBe('/a?page=3')
        ->and(PageCacheServer::untrackedUri('/a?page=3'))->toBe('/a?page=3');
});

it('keys pages by host and uri', function () {
    expect(PageCacheServer::key('Example.com', '/'))->toBe(PageCacheServer::key('example.com', '/'))
        ->and(PageCacheServer::key('example.com', '/a'))->not->toBe(PageCacheServer::key('example.com', '/b'))
        ->and(PageCacheServer::path('/base', 'abcdef'))->toBe(PageCacheServer::directory('/base').'/ab/abcdef.html');
});
