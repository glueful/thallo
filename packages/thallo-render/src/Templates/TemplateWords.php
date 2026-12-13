<?php

declare(strict_types=1);

namespace Thallo\Render\Templates;

use Twig\Node\Expression\ArrowFunctionExpression;
use Twig\Node\Expression\Binary\HasEveryBinary;
use Twig\Node\Expression\Binary\HasSomeBinary;
use Twig\Node\Expression\Binary\MatchesBinary;
use Twig\Node\Expression\Binary\ObjectDestructuringSetBinary;
use Twig\Node\Expression\Binary\RangeBinary;
use Twig\Node\Expression\Binary\SequenceDestructuringSetBinary;
use Twig\Node\Expression\Binary\SetBinary;
use Twig\Node\Expression\FilterExpression;
use Twig\Node\Expression\FunctionExpression;
use Twig\Node\Expression\ListExpression;
use Twig\Node\Expression\MethodCallExpression;
use Twig\Node\Expression\TestExpression;
use Twig\Node\Expression\Unary\SpreadUnary;
use Twig\Node\Node;
use Twig\Node\TypeNode;

/**
 * What {@see TemplateLinter} says of a construct that {@see TemplatePolicy::NODE_CLASSES} does not have, as the
 * template's author wrote it: the class that Twig makes of it means nothing to them.
 */
final class TemplateWords
{
    private const ASSIGNMENT = 'Operator "=" is not allowed. Use {% set name = value %}.';
    private const ARROW = 'Arrow functions (x => ...) are not allowed.';

    public static function refusing(Node $node): string
    {
        $tag = (string) $node->getNodeTag();
        return match (true) {
            $tag !== '' => "Tag \"{$tag}\" is not allowed.",
            $node instanceof FilterExpression => "Filter \"{$node->getAttribute('name')}\" is not allowed.",
            $node instanceof FunctionExpression => "Function \"{$node->getAttribute('name')}\" is not allowed.",
            $node instanceof TestExpression => "Test \"{$node->getAttribute('name')}\" is not allowed.",
            $node instanceof MethodCallExpression => 'Method calls are not allowed.',
            $node instanceof MatchesBinary => 'Operator "matches" is not allowed.',
            $node instanceof HasSomeBinary => 'Operator "has some" is not allowed.',
            $node instanceof HasEveryBinary => 'Operator "has every" is not allowed.',
            $node instanceof RangeBinary => 'Operator ".." is not allowed.',
            $node instanceof SpreadUnary => 'Operator "..." is not allowed.',
            $node instanceof SetBinary,
            $node instanceof SequenceDestructuringSetBinary,
            $node instanceof ObjectDestructuringSetBinary => self::ASSIGNMENT,
            $node instanceof ArrowFunctionExpression,
            $node instanceof ListExpression => self::ARROW,
            $node instanceof TypeNode => 'Tag "types" is not allowed.',
            default => 'Something on this line is not allowed in a template.',
        };
    }

    /** Whether it is only ever a part of something that is refused by the same words. */
    public static function isPart(Node $node): bool
    {
        return $node instanceof ListExpression || $node instanceof TypeNode;
    }
}
