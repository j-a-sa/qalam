<?php

declare(strict_types=1);

namespace App\Themes\Twig;

use Twig\Node\Node;
use Twig\Token;
use Twig\TokenParser\AbstractTokenParser;

/**
 * {% cache 'sidebar' %}...{% endcache %} or {% cache 'sidebar' 600 %}...{% endcache %}: keeps the
 * rendered part of a template in the object cache (see Fragments) for anonymous visitors.
 */
final class CacheTokenParser extends AbstractTokenParser
{
    public function parse(Token $token): Node
    {
        $stream = $this->parser->getStream();
        $key = $this->parser->parseExpression();
        $ttl = $stream->test(Token::BLOCK_END_TYPE) ? null : $this->parser->parseExpression();
        $stream->expect(Token::BLOCK_END_TYPE);
        $body = $this->parser->subparse(fn (Token $token) => $token->test('endcache'), true);
        $stream->expect(Token::BLOCK_END_TYPE);

        return new CacheNode($key, $ttl, $body, $token->getLine());
    }

    public function getTag(): string
    {
        return 'cache';
    }
}
