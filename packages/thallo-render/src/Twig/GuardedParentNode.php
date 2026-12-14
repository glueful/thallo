<?php

declare(strict_types=1);

namespace Thallo\Render\Twig;

use Twig\Attribute\YieldReady;
use Twig\Compiler;
use Twig\Node\Node;

/**
 * Gives a template that extends another a getParent() that goes through
 * {@see RenderDepthExtension::parentOf()}. Every search of the parents asks there: for a block,
 * for the block names and for a macro.
 */
#[YieldReady]
final class GuardedParentNode extends Node
{
    public function compile(Compiler $compiler): void
    {
        $compiler
            ->write("public function getParent(array \$context): Template|false\n", "{\n")
            ->indent()
            ->write('return $this->env->getExtension(')
            ->repr(RenderDepthExtension::class)
            ->raw(")->parentOf(\$this, fn () => parent::getParent(\$context));\n")
            ->outdent()
            ->write("}\n\n");
    }
}
