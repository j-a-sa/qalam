<?php

declare(strict_types=1);

namespace App\Themes\Twig;

use Twig\Attribute\YieldReady;
use Twig\Compiler;
use Twig\Node\Expression\AbstractExpression;
use Twig\Node\Node;

#[YieldReady]
final class CacheNode extends Node
{
    public function __construct(AbstractExpression $key, ?AbstractExpression $ttl, Node $body, int $lineno)
    {
        $nodes = ['key' => $key, 'body' => $body];

        if ($ttl !== null) {
            $nodes['ttl'] = $ttl;
        }

        parent::__construct($nodes, [], $lineno);
    }

    public function compile(Compiler $compiler): void
    {
        $compiler
            ->addDebugInfo($this)
            ->write('yield \\App\\Themes\\Fragments::remember(')
            ->subcompile($this->getNode('key'))
            ->raw(', ');

        if ($this->hasNode('ttl')) {
            $compiler->subcompile($this->getNode('ttl'));
        } else {
            $compiler->raw('null');
        }

        $compiler
            ->raw(", fn () => implode('', iterator_to_array((function () use (&\$context, \$macros, \$blocks) {\n")
            ->indent()
            ->subcompile($this->getNode('body'))
            ->write("return; yield;\n")
            ->outdent()
            ->write("})(), false)));\n");
    }
}
