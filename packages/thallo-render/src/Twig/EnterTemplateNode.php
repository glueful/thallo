<?php

declare(strict_types=1);

namespace Thallo\Render\Twig;

use Twig\Attribute\YieldReady;
use Twig\Compiler;
use Twig\Node\Node;

/** Counts a template, block or macro in, and opens the `try` that LeaveTemplateNode closes. */
#[YieldReady]
final class EnterTemplateNode extends Node
{
    public function __construct(string $what)
    {
        parent::__construct([], ['what' => $what]);
    }

    public function compile(Compiler $compiler): void
    {
        // Before the try: an entry that is refused must not be counted out.
        $compiler
            ->write('$this->extensions[')
            ->repr(RenderDepthExtension::class)
            ->raw(']->enter(')
            ->repr($this->getAttribute('what'))
            ->raw(");\n")
            ->write("try {\n")
            ->indent();
    }
}
