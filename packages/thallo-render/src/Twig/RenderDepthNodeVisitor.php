<?php

declare(strict_types=1);

namespace Thallo\Render\Twig;

use Twig\Environment;
use Twig\Node\BlockNode;
use Twig\Node\BodyNode;
use Twig\Node\MacroNode;
use Twig\Node\ModuleNode;
use Twig\Node\Node;
use Twig\Node\Nodes;
use Twig\NodeVisitor\NodeVisitorInterface;

/** Puts every template, block and macro between an enter and a leave, as Twig's profiler does. */
final class RenderDepthNodeVisitor implements NodeVisitorInterface
{
    /** The template being visited: a block or macro node does not know its own. */
    private string $template = '';

    public function enterNode(Node $node, Environment $env): Node
    {
        if ($node instanceof ModuleNode) {
            $this->template = (string) $node->getTemplateName();
        }
        return $node;
    }

    public function leaveNode(Node $node, Environment $env): Node
    {
        if ($node instanceof ModuleNode) {
            $node->setNode('display_start', new Nodes([
                new EnterTemplateNode($this->template),
                $node->getNode('display_start'),
            ]));
            $node->setNode('display_end', new Nodes([$node->getNode('display_end'), new LeaveTemplateNode()]));
            if ($node->hasNode('parent')) {
                $node->setNode('class_end', new Nodes([$node->getNode('class_end'), new GuardedParentNode()]));
            }
            // `use` loads its templates as this one is constructed, before anything is displayed
            // and before the template has its own $this->env.
            if (count($node->getNode('traits')) > 0) {
                $node->setNode('constructor_start', new Nodes([
                    new EnterTemplateNode($this->template, '$env'),
                    $node->getNode('constructor_start'),
                ]));
                $node->setNode('constructor_end', new Nodes([
                    $node->getNode('constructor_end'),
                    new LeaveTemplateNode('$env'),
                ]));
            }
        } elseif ($node instanceof BlockNode || $node instanceof MacroNode) {
            $node->setNode('body', new BodyNode([
                new EnterTemplateNode($this->template . '#' . $node->getAttribute('name')),
                $node->getNode('body'),
                new LeaveTemplateNode(),
            ]));
        }
        return $node;
    }

    public function getPriority(): int
    {
        return 0;
    }
}
