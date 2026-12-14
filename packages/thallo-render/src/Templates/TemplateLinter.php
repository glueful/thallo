<?php

declare(strict_types=1);

namespace Thallo\Render\Templates;

use Thallo\Contracts\Style\BlockStyleRegistry;
use Thallo\Contracts\Style\StyleSchema;
use Thallo\Contracts\Style\StyleTargets;
use Thallo\Render\RenderContextExtension;
use Twig\Environment;
use Twig\Error\SyntaxError;
use Twig\Loader\ArrayLoader;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Expression\FilterExpression;
use Twig\Node\Expression\FunctionExpression;
use Twig\Node\Expression\GetAttrExpression;
use Twig\Node\Expression\TestExpression;
use Twig\Node\Expression\Variable\ContextVariable;
use Twig\Node\ImportNode;
use Twig\Node\IncludeNode;
use Twig\Node\Node;
use Twig\Node\TextNode;
use Twig\Source;
use Twig\Template;

/**
 * THE enforcement engine for DB-authored templates (spec §4): parses the source in a
 * scratch environment (same extension set, so the render functions parse) and walks
 * the AST against TemplatePolicy. No runtime sandbox exists — what this scan allows
 * is what renders. Soundness rests on the render context being arrays/scalars only.
 *
 * Runs at SAVE (→ 422 with line numbers), and the policy part of it again in
 * DatabaseTemplateLoader before the source ever reaches the compiler (rows written around
 * the API stay enforced).
 */
final class TemplateLinter
{
    public function __construct(
        private readonly RenderContextExtension $extension,
        /** Block style declarations (spec §2.5): null = the target rules never apply. */
        private readonly ?BlockStyleRegistry $styleRegistry = null,
    ) {
    }

    /**
     * The style-target rules ALONE, against targets the block type does not have yet: what a
     * block's template would violate if its type were given `$targets` (a syntax error is a
     * violation too). The full policy is {@see lint()}, which reads the type's stored declaration.
     *
     * @return list<array{line:int,message:string}> empty = the template honours them
     */
    public function lintTargets(string $source, string $name, StyleTargets $targets): array
    {
        $env = new Environment(new ArrayLoader([]), ['autoescape' => 'html']);
        $env->addExtension($this->extension);
        try {
            $module = $env->parse($env->tokenize(new Source($source, $name)));
        } catch (SyntaxError $e) {
            return [['line' => max(1, $e->getTemplateLine()), 'message' => $e->getRawMessage()]];
        }
        return TargetLint::lint($module, $targets);
    }

    /**
     * A first template for a block type that has none, shaped to pass {@see lint()}: the type's
     * layout-item target (or its first) on the outermost element, each other target inside it, and
     * one element per slot rendering its children. Null for a path that is not a block template.
     */
    public function starterFor(string $path): ?string
    {
        if (preg_match('~\Ablocks/([a-z][a-z0-9_-]*)\.twig\z~', $path, $m) !== 1) {
            return null;
        }
        $type = $m[1];
        $targets = $this->styleRegistry?->targetsFor($type);
        $names = $targets?->names() ?? [];
        $outer = $targets?->targetFor('layout.span') ?? ($names[0] ?? null);
        $inline = ($this->styleRegistry?->flagsFor($type)['renders_children_inline'] ?? false) === true;
        $slots = $inline ? [] : ($this->styleRegistry?->regionsFor($type) ?? []);

        // style_element() writes an element's classes, its custom-length variables and its target's
        // attributes together (custom style values spec §3.4).
        $lines = ["{# {$type}: this block's fields are under data, for example {{ data.title }} #}"];
        $lines[] = $outer === null
            ? "<div class=\"thallo-block thallo-block-{$type}\">"
            : "<div{{ style_element('{$outer}', 'thallo-block thallo-block-{$type}') }}>";
        foreach ($names as $name) {
            if ($name !== $outer) {
                $lines[] = "  <div{{ style_element('{$name}') }}></div>";
            }
        }
        // Each part the template draws itself (a links block's links); the children draw theirs.
        foreach ($targets?->parts() ?? [] as $part) {
            if (!$targets->drawnByChildren($part)) {
                $lines[] = "  <div{{ style_element('{$part}') }}></div>";
            }
        }
        foreach ($slots as $slot) {
            $lines[] = "  <div{{ slot_attrs('{$slot}') }}>{{ blocks(data.{$slot}) }}</div>";
        }
        $lines[] = '</div>';

        return implode("\n", $lines) . "\n";
    }

    /**
     * Which of a block template's own targets can carry custom lengths (custom style values spec
     * §3.4.1, §3.6). Only targets that hold a custom-capable path are listed: `supported` when
     * every element drawing one does so through `style_element()`, `unsupported` when any draws
     * it through `style_classes()` — that element would never carry the variables. A target the
     * template does not draw is in neither; a part the block's children draw is decided by their
     * templates ({@see parentCustomValueParts()}). Declaration order. A source that does not parse
     * lists nothing.
     *
     * @return array{supported: list<string>, unsupported: list<string>}
     */
    public function customValueTargets(string $source, string $name, StyleTargets $targets): array
    {
        $module = $this->parse($source, $name);
        $helpers = [];
        foreach ($module === null ? [] : StyleCalls::in($module) as ['helper' => $helper, 'args' => $args]) {
            if ($helper !== 'style_classes' && $helper !== 'style_element') {
                continue;
            }
            $drawn = [StyleCalls::constant($args['target'] ?? null)];
            if ($helper === 'style_element') {
                $drawn = [...$drawn, ...(StyleCalls::constantList($args['also'] ?? null) ?? [])];
            }
            foreach (array_filter($drawn, 'is_string') as $target) {
                $helpers[$target][] = $helper;
            }
        }
        $out = ['supported' => [], 'unsupported' => []];
        foreach ([...$targets->names(), ...$targets->parts()] as $target) {
            if (!isset($helpers[$target]) || !self::holdsCustomPath($targets, $target)) {
                continue;
            }
            $out[in_array('style_classes', $helpers[$target], true) ? 'unsupported' : 'supported'][] = $target;
        }
        return $out;
    }

    /**
     * Which targets each part is drawn over on one element (gradient backgrounds): a
     * `style_element(target, also: [...])` call draws every `also` part above the target and the
     * parts listed before it, and the server composes their settings as one. Part => one stack per
     * distinct element, highest first, in template order. `over` alone and the older helpers draw
     * nothing over anything. A source that does not parse lists nothing.
     *
     * @return array<string, list<list<string>>>
     */
    public function drawnOver(string $source, string $name): array
    {
        $module = $this->parse($source, $name);
        $out = [];
        foreach ($module === null ? [] : StyleCalls::in($module) as ['helper' => $helper, 'args' => $args]) {
            $target = StyleCalls::constant($args['target'] ?? null);
            if ($helper !== 'style_element' || $target === null) {
                continue;
            }
            $below = [$target];
            foreach (StyleCalls::constantList($args['also'] ?? null) ?? [] as $part) {
                if (!in_array($below, $out[$part] ?? [], true)) {
                    $out[$part][] = $below;
                }
                array_unshift($below, $part);
            }
        }
        return $out;
    }

    /**
     * The parent block's parts a child template draws (`style_element(…, parent: part)` or
     * `parent_style_classes(part)`), split the same way: `unsupported` when any drawing goes through
     * `parent_style_classes()`. Whether the part can hold a custom path is the parent type's to say.
     *
     * @return array{supported: list<string>, unsupported: list<string>}
     */
    public function parentCustomValueParts(string $source, string $name): array
    {
        $module = $this->parse($source, $name);
        $helpers = [];
        foreach ($module === null ? [] : StyleCalls::in($module) as ['helper' => $helper, 'args' => $args]) {
            $part = match ($helper) {
                'style_element' => StyleCalls::constant($args['parent'] ?? null),
                'parent_style_classes' => StyleCalls::constant($args['part'] ?? null),
                default => null,
            };
            if ($part !== null) {
                $helpers[$part][] = $helper;
            }
        }
        $out = ['supported' => [], 'unsupported' => []];
        foreach ($helpers as $part => $used) {
            $out[in_array('parent_style_classes', $used, true) ? 'unsupported' : 'supported'][] = (string) $part;
        }
        return $out;
    }

    /**
     * The save advisory (custom style values spec §3.6): one line per declared target or part of
     * the block type this template renders that holds a custom-capable path but is drawn through
     * the older helpers. Never blocks a save; empty for anything but a block template.
     *
     * @return list<string>
     */
    public function customValueWarnings(string $source, string $name): array
    {
        if (preg_match('~\Ablocks/([a-z][a-z0-9_-]*)\.twig\z~', $name, $m) !== 1) {
            return [];
        }
        $targets = $this->styleRegistry?->targetsFor($m[1]);
        if ($targets === null) {
            return [];
        }
        return array_map(
            static fn (string $target): string
                => "{$target}: custom values will not apply until this element uses style_element()",
            $this->customValueTargets($source, $name, $targets)['unsupported'],
        );
    }

    /** Whether a target or part owns a path that takes a custom length (custom style values spec §2). */
    public static function holdsCustomPath(StyleTargets $targets, string $target): bool
    {
        if (!$targets->takesCustom($target)) {
            return false;
        }
        $paths = $targets->isPart($target)
            ? $targets->partCapabilities($target)->paths()
            : $targets->stylePathsFor($target);
        return array_intersect($paths, StyleSchema::LITERAL_PATHS) !== [];
    }

    private function parse(string $source, string $name): ?Node
    {
        $env = new Environment(new ArrayLoader([]), ['autoescape' => 'html']);
        $env->addExtension($this->extension);
        try {
            return $env->parse($env->tokenize(new Source($source, $name)));
        } catch (SyntaxError) {
            return null;
        }
    }

    /**
     * Everything a template is held to when it is saved, uploaded or checked: the policy, and for a
     * block's template what its type asks of it today.
     *
     * @return list<array{line:int,message:string}> empty = clean
     */
    public function lint(string $source, string $name = 'template.twig'): array
    {
        return $this->violations($source, $name, true);
    }

    /**
     * The policy ALONE: what a template may use at all. It is the same answer for as long as
     * TemplatePolicy::CACHE_VERSION and the version of Twig are, so it is what a template in use is
     * held to; what a block's type asks changes with the type, and only says how well the template
     * goes with it.
     *
     * @return list<array{line:int,message:string}> empty = it may be drawn
     */
    public function lintPolicy(string $source, string $name = 'template.twig'): array
    {
        return $this->violations($source, $name, false);
    }

    /**
     * Whether the site uses an edit that is saved: it passes over one that the policy refuses by now
     * ({@see DatabaseTemplateLoader}). One over a limit is not read, which could end PHP, and counts as used.
     */
    public function isDrawn(string $source, string $name): bool
    {
        return TemplateLimits::problems($source) !== [] || $this->lintPolicy($source, $name) === [];
    }

    /** @return list<array{line:int,message:string}> */
    private function violations(string $source, string $name, bool $withItsType): array
    {
        $env = new Environment(new ArrayLoader([]), ['autoescape' => 'html']);
        $env->addExtension($this->extension);
        try {
            $module = $env->parse($env->tokenize(new Source($source, $name)));
        } catch (SyntaxError $e) {
            return [['line' => max(1, $e->getTemplateLine()), 'message' => $e->getRawMessage()]];
        }

        $violations = [];
        // extends target (module-level): constant string only (spec §4).
        if ($module->hasNode('parent') && !$module->getNode('parent') instanceof ConstantExpression) {
            $violations[] = [
                'line' => $module->getNode('parent')->getTemplateLine(),
                'message' => 'extends target must be a constant string.',
            ];
        }
        $this->walk($module, $violations);
        // Style-target rules (visual builder spec §2.5) for a block template whose type declares
        // targets: `blocks/{type}.twig` is the name the render loads it by.
        if ($withItsType && preg_match('~\Ablocks/([a-z][a-z0-9_-]*)\.twig\z~', $name, $m) === 1) {
            $targets = $this->styleRegistry?->targetsFor($m[1]);
            if ($targets !== null) {
                $violations = array_merge($violations, TargetLint::lint($module, $targets));
            }
            // Slot rules (visual builder spec §5.4): a type with blocks fields names each slot's
            // element, unless it renders its children's data inline.
            $slots = $this->styleRegistry?->regionsFor($m[1]) ?? [];
            $inline = ($this->styleRegistry?->flagsFor($m[1])['renders_children_inline'] ?? false) === true;
            if ($slots !== [] && !$inline) {
                $violations = array_merge($violations, SlotLint::lint($module, $slots));
            }
        }
        usort($violations, static fn (array $a, array $b): int => $a['line'] <=> $b['line']);
        return $violations;
    }

    /** @param list<array{line:int,message:string}> $violations */
    private function walk(Node $node, array &$violations): void
    {
        $this->check($node, $violations);
        foreach ($node as $child) {
            if ($child instanceof Node) {
                $this->walk($child, $violations);
            }
        }
    }

    /** @param list<array{line:int,message:string}> $violations */
    private function check(Node $node, array &$violations): void
    {
        $line = max(1, $node->getTemplateLine());
        $deny = static function (string $message) use (&$violations, $line): void {
            $violations[] = ['line' => $line, 'message' => $message];
        };

        // Unknown node classes: default-deny (spec §4) — checked FIRST so a novel
        // construct is reported even when it carries no tag/name. Children are still
        // walked by walk() (nested violations get their own lines).
        if (!TemplatePolicy::isAllowedNodeClass($node::class)) {
            $message = TemplateWords::refusing($node);
            // An arrow function's names, say, are said once, with the function.
            if (!TemplateWords::isPart($node) || !in_array(compact('line', 'message'), $violations, true)) {
                $deny($message);
            }
            return;
        }

        $tag = $node->getNodeTag();
        if ($tag !== null && $tag !== '' && !in_array($tag, TemplatePolicy::TAGS, true)) {
            $deny(sprintf('Tag "%s" is not allowed.', $tag));
        }

        if ($node instanceof FilterExpression) {
            $filterName = (string) $node->getAttribute('name');
            if (!in_array($filterName, TemplatePolicy::FILTERS, true)) {
                $deny(sprintf('Filter "%s" is not allowed.', $filterName));
            }
            if (
                in_array($filterName, TemplatePolicy::FILTERS_WITHOUT_ARGUMENT, true)
                && count($node->getNode('arguments')) > 0
            ) {
                $deny(sprintf('Filter "%s" takes no argument here.', $filterName));
            }
        }

        if ($node instanceof FunctionExpression) {
            $functionName = (string) $node->getAttribute('name');
            if (!in_array($functionName, TemplatePolicy::FUNCTIONS, true)) {
                $deny(sprintf('Function "%s" is not allowed.', $functionName));
            }
            // include() function target: constant string only (spec §4).
            if ($functionName === 'include') {
                $args = $node->getNode('arguments');
                $first = null;
                foreach ($args as $arg) {
                    $first = $arg;
                    break;
                }
                if (!$first instanceof ConstantExpression) {
                    $deny('include target must be a constant string.');
                }
            }
        }

        // Specialized nodes that replaced a function call (parent, block, attribute…)
        // stash the original name — police it like a normal function (Twig 3.27).
        if ($node->hasAttribute('sandboxed_function_name')) {
            $stashed = (string) $node->getAttribute('sandboxed_function_name');
            if (!in_array($stashed, TemplatePolicy::FUNCTIONS, true)) {
                $deny(sprintf('Function "%s" is not allowed.', $stashed));
            }
        }

        if ($node instanceof TestExpression) {
            $testName = (string) $node->getAttribute('name');
            if (!in_array($testName, TemplatePolicy::TESTS, true)) {
                $deny(sprintf('Test "%s" is not allowed.', $testName));
            }
        }

        if (
            $node instanceof GetAttrExpression
            && $node->getAttribute('type') === Template::METHOD_CALL
        ) {
            $deny('Method calls are not allowed.');
        }

        if ($node instanceof IncludeNode && !$node->getNode('expr') instanceof ConstantExpression) {
            $deny('include target must be a constant string.');
        }

        // The managed settings system emits no inline styles (visual builder spec §2.5): a
        // template never writes a `style=` attribute or a `<style>` element. The three inline
        // style emitters — theme_colors_style(), theme_style_scope() and font_faces_style(),
        // variables and @font-face only — are functions, so their output never appears here.
        if ($node instanceof TextNode) {
            $text = (string) $node->getAttribute('data');
            if (preg_match('/(?<![\w-])style\s*=/i', $text) === 1) {
                $deny('Inline style attributes are not allowed: style through settings or the theme stylesheet.');
            }
            if (preg_match('/<style\b/i', $text) === 1) {
                $deny(
                    'Inline <style> elements are not allowed: theme_colors_style(), theme_style_scope() and '
                        . 'font_faces_style() are the only inline style emitters.',
                );
            }
        }

        // Import target: ONLY the self-import shape (spec §4, gate-audit amendment —
        // task 7). Twig itself special-cases this exact shape at compile time
        // (ImportNode::compile(): ContextVariable named "_self" compiles to `$this`
        // instead of a `$this->load(...)` call) — matching that check means an import
        // of anything else always resolves through the loader, i.e. an arbitrary
        // template path. `{% import 'layout.twig' as x %}` denied; `{% import _self as
        // x %}` allowed — every shipped macro user already uses only the latter.
        if ($node instanceof ImportNode) {
            $expr = $node->getNode('expr');
            if (!($expr instanceof ContextVariable && $expr->getAttribute('name') === '_self')) {
                $deny('import target must be "_self" (e.g. {% import _self as x %}).');
            }
        }
    }
}
