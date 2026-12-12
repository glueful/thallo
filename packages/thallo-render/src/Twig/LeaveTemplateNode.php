<?php

declare(strict_types=1);

namespace Thallo\Render\Twig;

use Twig\Attribute\YieldReady;
use Twig\Compiler;
use Twig\Node\Node;

/** Counts out what EnterTemplateNode counted in, however the render ended. */
#[YieldReady]
final class LeaveTemplateNode extends Node
{
    public function compile(Compiler $compiler): void
    {
        $compiler
            ->outdent()
            ->write("} finally {\n")
            ->indent()
            ->write('$this->extensions[')
            ->repr(RenderDepthExtension::class)
            ->raw("]->leave();\n")
            ->outdent()
            ->write("}\n");
    }
}
