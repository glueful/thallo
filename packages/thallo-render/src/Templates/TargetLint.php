<?php

declare(strict_types=1);

namespace Thallo\Render\Templates;

use Thallo\Contracts\Style\StyleTargets;
use Thallo\Contracts\ThemeBlocks\BlockDefinition;
use Twig\Node\Node;

/**
 * The style-target rules of the template lint (visual builder spec §2.5), applied to a block
 * template whose type declares targets: every declared target is styled somewhere in the
 * template, no undeclared target is styled, and a target name is always a constant string (a
 * computed name could never be checked here, so it is not allowed).
 *
 * Plus the layout-item rule (container-layout spec §3.6): the target that carries `layout.item`
 * must be the block's OUTERMOST element, because that element is what participates in a parent
 * container's flex or grid layout. The linter sees Twig nodes, not HTML, so the rule is expressed
 * the way it holds in every template: the item target is the FIRST target styled in the template.
 */
final class TargetLint
{
    public static function of(BlockDefinition $block): ?StyleTargets
    {
        return $block->styleTargets === null ? null : StyleTargets::fromDeclaration($block->styleTargets);
    }

    private const HELPERS = ['style_classes', 'style_attrs', 'style_element'];

    /** @return list<array{line:int,message:string}> */
    public static function lint(Node $module, StyleTargets $targets): array
    {
        $violations = [];
        $used = [];
        $order = [];
        self::walk($module, $targets, $used, $violations, $order);

        // The item target is styled first: a later one would be an inner element, which does not
        // participate in the parent's layout.
        $item = $targets->targetFor('layout.span');
        if ($item !== null && $order !== [] && $order[0] !== $item) {
            $violations[] = [
                'line' => 1,
                'message' => sprintf(
                    'layout.item target "%s" must be the template\'s outermost element: '
                        . '"%s" is styled first.',
                    $item,
                    $order[0],
                ),
            ];
        }
        foreach ($targets->names() as $name) {
            if (!isset($used[$name])) {
                $violations[] = [
                    'line' => 1,
                    'message' => sprintf(
                        'Declared style target "%s" is never styled: add style_element(\'%s\') to its element.',
                        $name,
                        $name,
                    ),
                ];
            }
        }
        // A part (a links block's links) is styled the same way, on each element it names — unless
        // the block's children draw it (parent_style_classes() in THEIR templates).
        foreach ($targets->parts() as $name) {
            if (!isset($used[$name]) && !$targets->drawnByChildren($name)) {
                $violations[] = [
                    'line' => 1,
                    'message' => sprintf(
                        'Declared style part "%s" is never styled: add style_element(\'%s\') to its elements.',
                        $name,
                        $name,
                    ),
                ];
            }
        }
        return $violations;
    }

    /**
     * @param array<string, true> $used
     * @param list<array{line:int,message:string}> $violations
     * @param list<string> $order the targets styled, in template order
     */
    private static function walk(
        Node $node,
        StyleTargets $targets,
        array &$used,
        array &$violations,
        array &$order,
    ): void {
        $declared = static fn (string $name): bool
            => in_array($name, $targets->names(), true) || $targets->isPart($name);
        $undeclared = static fn (int $line, string $name): array => [
            'line' => $line,
            'message' => sprintf('Style target "%s" is not declared by the block type.', $name),
        ];
        $draw = static function (string $name) use ($targets, &$used, &$order): void {
            $used[$name] = true;
            // The outermost-element rule orders targets; a part is inside the block.
            if (!$targets->isPart($name) && !in_array($name, $order, true)) {
                $order[] = $name;
            }
        };
        foreach (StyleCalls::in($node) as $call) {
            ['helper' => $helper, 'line' => $line, 'args' => $args] = $call;
            if (!in_array($helper, self::HELPERS, true)) {
                continue;
            }
            $name = StyleCalls::constant($args['target'] ?? null);
            if ($name === null) {
                $violations[] = ['line' => $line, 'message' => "{$helper}() target must be a constant string."];
            } elseif (!$declared($name)) {
                $violations[] = $undeclared($line, $name);
            } elseif ($helper !== 'style_attrs') {
                $draw($name);
            }
            if ($helper !== 'style_element') {
                continue;
            }
            // `over` only takes the part above's values out of the target's; it draws nothing
            // (custom style values spec §3.4.1). `also` draws each part it names on this element.
            if (isset($args['over'])) {
                $over = StyleCalls::constant($args['over']);
                if ($over === null) {
                    $violations[] = ['line' => $line, 'message' => 'style_element() over must be a constant string.'];
                } elseif (!$declared($over)) {
                    $violations[] = $undeclared($line, $over);
                }
            }
            if (isset($args['also'])) {
                $also = StyleCalls::constantList($args['also']);
                if ($also === null || in_array(null, $also, true)) {
                    $violations[] = [
                        'line' => $line,
                        'message' => 'style_element() also must be a list of constant strings.',
                    ];
                }
                foreach (array_filter($also ?? [], 'is_string') as $part) {
                    if ($declared($part)) {
                        $draw($part);
                    } else {
                        $violations[] = $undeclared($line, $part);
                    }
                }
            }
            if (isset($args['parent']) && StyleCalls::constant($args['parent']) === null) {
                $violations[] = ['line' => $line, 'message' => 'style_element() parent must be a constant string.'];
            }
        }
    }
}
