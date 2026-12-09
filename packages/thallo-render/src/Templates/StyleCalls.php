<?php

declare(strict_types=1);

namespace Thallo\Render\Templates;

use Twig\Node\Expression\ArrayExpression;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Expression\FunctionExpression;
use Twig\Node\Node;

/**
 * The style-helper calls in a parsed template, in template order, each argument under its
 * parameter name whether the call passed it by position or by name — what the target lint and the
 * custom-value advisory (custom style values spec §3.4.1) read to decide what an element draws.
 */
final class StyleCalls
{
    /** Each helper's parameters, in position order. */
    private const PARAMETERS = [
        'style_classes' => ['target', 'over', 'hover'],
        'style_attrs' => ['target'],
        'style_element' => ['target', 'base', 'over', 'also', 'parent', 'hover'],
        'parent_style_classes' => ['part', 'ownPart'],
    ];

    /** @return list<array{helper: string, line: int, args: array<string, Node>}> */
    public static function in(Node $module): array
    {
        $calls = [];
        self::walk($module, $calls);
        return $calls;
    }

    /** The argument's value when it is a constant string; null for anything else, absent included. */
    public static function constant(?Node $argument): ?string
    {
        if (!$argument instanceof ConstantExpression) {
            return null;
        }
        $value = $argument->getAttribute('value');
        return is_string($value) ? $value : null;
    }

    /**
     * The argument's entries when it is a literal list: each a constant string, or null where an
     * entry is computed. Null when the argument is not a literal list.
     *
     * @return list<?string>|null
     */
    public static function constantList(?Node $argument): ?array
    {
        if (!$argument instanceof ArrayExpression) {
            return null;
        }
        $out = [];
        foreach ($argument->getKeyValuePairs() as $pair) {
            $out[] = self::constant($pair['value']);
        }
        return $out;
    }

    /** @param list<array{helper: string, line: int, args: array<string, Node>}> $calls */
    private static function walk(Node $node, array &$calls): void
    {
        if ($node instanceof FunctionExpression) {
            $helper = (string) $node->getAttribute('name');
            $parameters = self::PARAMETERS[$helper] ?? null;
            if ($parameters !== null) {
                $args = [];
                foreach ($node->getNode('arguments') as $key => $argument) {
                    $name = is_int($key) ? ($parameters[$key] ?? null) : (string) $key;
                    if ($name !== null) {
                        $args[$name] = $argument;
                    }
                }
                $calls[] = ['helper' => $helper, 'line' => max(1, $node->getTemplateLine()), 'args' => $args];
            }
        }
        foreach ($node as $child) {
            if ($child instanceof Node) {
                self::walk($child, $calls);
            }
        }
    }
}
