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
    /** @param string $env the PHP that reaches the Twig environment where this is written */
    public function __construct(string $what, string $env = '$this->env')
    {
        parent::__construct([], ['what' => $what, 'env' => $env]);
    }

    public function compile(Compiler $compiler): void
    {
        // Before the try: an entry that is refused must not be counted out.
        $compiler
            ->write($this->getAttribute('env') . '->getExtension(')
            ->repr(RenderDepthExtension::class)
            ->raw(')->enter(')
            ->repr($this->getAttribute('what'))
            ->raw(");\n")
            ->write("try {\n")
            ->indent();
    }
}
