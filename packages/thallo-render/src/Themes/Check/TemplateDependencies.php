<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Check;

use Thallo\Render\Templates\StyleCalls;
use Thallo\Render\Templates\TemplateLimits;
use Twig\Environment;
use Twig\Error\SyntaxError;
use Twig\Extension\ExtensionInterface;
use Twig\Loader\ArrayLoader;
use Twig\Node\BlockReferenceNode;
use Twig\Node\EmbedNode;
use Twig\Node\Expression\ArrowFunctionExpression;
use Twig\Node\Expression\Binary\AndBinary;
use Twig\Node\Expression\Binary\ElvisBinary;
use Twig\Node\Expression\Binary\NullCoalesceBinary;
use Twig\Node\Expression\Binary\OrBinary;
use Twig\Node\Expression\BlockReferenceExpression;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Expression\FunctionExpression;
use Twig\Node\Expression\ParentExpression;
use Twig\Node\Expression\Ternary\ConditionalTernary;
use Twig\Node\Expression\Variable\ContextVariable;
use Twig\Node\ForNode;
use Twig\Node\IfNode;
use Twig\Node\ImportNode;
use Twig\Node\IncludeNode;
use Twig\Node\MacroNode;
use Twig\Node\ModuleNode;
use Twig\Node\Node;
use Twig\Source;

/**
 * The other templates one template names. Each comes with its `kind`, the tag or function that
 * names it:
 *   - `extends`, `use`: always needed, whatever the template draws.
 *   - `include`: the tag or the function.
 *   - `embed`: an include of a small template written in place, which extends the target.
 *   - `block`: `block('name', 'other.twig')`, which draws one block of the other template.
 *   - `has block`: `block('name', 'other.twig') is defined`, which loads the other and draws nothing.
 *   - `import`: `import` or `from`, which takes the macros and draws nothing. `_self` is no target.
 *
 * `target` is null when it is not a constant string. `optional` is `ignore missing`. `conditional`
 * means the template can be drawn without this step: it sits in an `if`, a `for`, a macro, a
 * ternary, an `and`/`or`/`??`/`?:` or an arrow function, it draws only one block, or it sits in a
 * block this template leaves to its parent (or an embed to its target) to draw. `inBlock` means it sits in a
 * `{% block %}`, which a template that extends, embeds or uses this one may replace, and `block` is
 * that block's name; null when it is only a block of an embed, which nothing else replaces.
 * `replaces` are the target's blocks that `extends`, `use` or `embed` draws something else for, if it
 * has them: those this template, or the embed, has too and does not call `parent()` in. `embed` is the
 * number of the embed the step is, or uses for its own blocks; null for the template's own steps.
 *
 * @phpstan-type Dependency array{
 *   kind:'extends'|'include'|'block'|'use'|'embed'|'has block'|'import',
 *   target:?string, line:int, optional:bool, conditional:bool, inBlock:bool, block:?string,
 *   replaces:array<string, true>, embed:?int
 * }
 */
final class TemplateDependencies
{
    /** What is inside one of these may not run. */
    public const CONDITIONAL = [
        IfNode::class,
        ForNode::class,
        MacroNode::class,
        ConditionalTernary::class,
        AndBinary::class,
        OrBinary::class,
        NullCoalesceBinary::class,
        ElvisBinary::class,
        ArrowFunctionExpression::class,
    ];

    /** @var array<string, Dependency> */
    private array $found = [];

    /** The template itself, when an embed in it is walked. */
    private ?ModuleNode $template = null;

    /** @var array<string, int> a number for each block, whose name may be long */
    private array $blockNumbers = [];

    /** @var \WeakMap<ModuleNode, array<int, ModuleNode>> the templates each has in place, by index */
    private static \WeakMap $embedded;

    /** @param ExtensionInterface $extension the site's functions (RenderContextExtension) */
    public function __construct(private readonly ExtensionInterface $extension)
    {
    }

    /**
     * @param ModuleNode $module what {@see parse()} returns
     * @return list<Dependency> in line order
     */
    public function of(ModuleNode $module): array
    {
        $this->found = $this->blockNumbers = [];
        $this->template = $module;
        $this->module($module, false, false, null);
        $found = array_values($this->found);
        $this->template = null; // a large one is not kept
        $this->found = $this->blockNumbers = [];
        usort($found, static fn (array $a, array $b): int => $a['line'] <=> $b['line']);
        return $found;
    }

    /**
     * Null for a source that does not parse, which TemplateLinter reports, and for one over a limit,
     * which could end PHP here. The site goes on drawing such a theme or edit, so it is nothing to refuse
     * them for: only ThemeCheck and a save in the Theme editor do.
     */
    public function parse(string $source, string $name): ?ModuleNode
    {
        if (TemplateLimits::ofText($source) !== []) {
            return null;
        }
        $env = new Environment(new ArrayLoader([]), ['autoescape' => 'html']);
        $env->addExtension($this->extension);
        try {
            $tokens = $env->tokenize(new Source($source, $name));
            return TemplateLimits::ofTokens($tokens) === [] ? $env->parse($tokens) : null;
        } catch (SyntaxError) {
            return null;
        }
    }

    /** @param EmbedNode|null $embed the tag that wrote this module in place */
    private function module(
        ModuleNode $module,
        bool $conditional,
        bool $inBlock,
        ?string $block,
        ?EmbedNode $embed = null,
    ): void {
        $replaces = self::replacedBy($module);
        $index = $embed?->getAttribute('index');
        if ($module->hasNode('parent')) {
            $optional = $embed !== null && $embed->getAttribute('ignore_missing') === true;
            $kind = $embed === null ? 'extends' : 'embed';
            $this->add(
                $kind,
                $module->getNode('parent'),
                $optional,
                $conditional,
                $inBlock,
                $block,
                $replaces,
                $index,
            );
        }
        foreach ($module->getNode('traits') as $trait) {
            $this->add('use', $trait->getNode('template'), false, $conditional, $inBlock, $block, $replaces, $index);
        }
        $drawn = [];
        foreach (['parent', 'body', 'macros'] as $part) {
            if ($module->hasNode($part)) {
                $this->walk($module->getNode($part), $conditional, $inBlock, $block, $module, $drawn);
            }
        }
        // Not drawn here: whether they are is the parent's to say.
        foreach ($module->getNode('blocks') as $name => $body) {
            if (!isset($drawn[$name])) {
                $this->drawBlock((string) $name, true, $block, $module, $drawn);
            }
        }
    }

    /** @param array<string, array<int, true>> $drawn the module's blocks already walked, by `conditional` */
    private function walk(
        Node $node,
        bool $conditional,
        bool $inBlock,
        ?string $block,
        ModuleNode $module,
        array &$drawn,
    ): void {
        if ($node instanceof EmbedNode) {
            $embedded = self::embedded($module, $node);
            if ($embedded !== null) {
                $this->module($embedded, $conditional, $inBlock, $block, $node);
            }
        } elseif ($node instanceof IncludeNode) {
            $optional = $node->getAttribute('ignore_missing') === true;
            $this->add('include', $node->getNode('expr'), $optional, $conditional, $inBlock, $block);
        } elseif ($node instanceof FunctionExpression && $node->getAttribute('name') === 'include') {
            $this->includeFunction($node, $conditional, $inBlock, $block);
        } elseif ($node instanceof ImportNode) {
            $from = $node->getNode('expr');
            if (!$from instanceof ContextVariable || $from->getAttribute('name') !== '_self') {
                $this->add('import', $from, false, $conditional, $inBlock, $block);
            }
        } elseif ($node instanceof BlockReferenceExpression && $node->hasNode('template')) {
            $kind = $node->isDefinedTestEnabled() ? 'has block' : 'block';
            $this->add($kind, $node->getNode('template'), false, true, $inBlock, $block);
        } elseif ($node instanceof BlockReferenceExpression && !$node->isDefinedTestEnabled()) {
            // `block('a') is defined` draws nothing.
            $name = (string) StyleCalls::constant($node->getNode('name'));
            $this->drawBlock($name, $conditional, $block, $module, $drawn);
        } elseif ($node instanceof BlockReferenceNode) {
            $this->drawBlock((string) $node->getAttribute('name'), $conditional, $block, $module, $drawn);
        }
        $conditional = $conditional || in_array($node::class, self::CONDITIONAL, true);
        foreach ($node as $child) {
            $this->walk($child, $conditional, $inBlock, $block, $module, $drawn);
        }
    }

    /**
     * Twig keeps a block's body apart from the place that draws it, which is what decides whether
     * the body always runs.
     *
     * @param ?string $within the block it is drawn in
     * @param array<string, array<int, true>> $drawn
     */
    private function drawBlock(
        string $name,
        bool $conditional,
        ?string $within,
        ModuleNode $module,
        array &$drawn,
    ): void {
        $blocks = $module->getNode('blocks');
        if ($blocks->hasNode($name) && !isset($drawn[$name][(int) $conditional])) {
            $drawn[$name][(int) $conditional] = true;
            $block = $module === $this->template ? $name : $within;
            $this->walk($blocks->getNode($name), $conditional, true, $block, $module, $drawn);
        }
    }

    /** @return array<string, true> the blocks a template has in place of its parent's, all of them */
    private static function replacedBy(ModuleNode $module): array
    {
        if (!$module->hasNode('parent') && count($module->getNode('traits')) === 0) {
            return [];
        }
        $names = [];
        foreach ($module->getNode('blocks') as $name => $block) {
            if (!self::callsParent($block)) {
                $names[$name] = true;
            }
        }
        return $names;
    }

    private static function callsParent(Node $node): bool
    {
        if ($node instanceof ParentExpression) {
            return true;
        }
        foreach ($node as $child) {
            if (self::callsParent($child)) {
                return true;
            }
        }
        return false;
    }

    private function includeFunction(
        FunctionExpression $node,
        bool $conditional,
        bool $inBlock,
        ?string $block,
    ): void {
        ['target' => $target, 'optional' => $optional] = self::included($node);
        $this->add('include', $target, $optional, $conditional, $inBlock, $block);
    }

    /** @return array{target:Node, optional:bool} what a call of `include()` draws */
    public static function included(FunctionExpression $node): array
    {
        $arguments = $node->getNode('arguments');
        $target = null;
        $ignoreMissing = null;
        foreach ($arguments as $key => $argument) {
            if ($key === 0 || $key === 'template') {
                $target = $argument;
            } elseif ($key === 3 || $key === 'ignore_missing' || $key === 'ignoreMissing') {
                $ignoreMissing = $argument;
            }
        }
        $optional = $ignoreMissing instanceof ConstantExpression && $ignoreMissing->getAttribute('value') === true;
        return ['target' => $target ?? $node, 'optional' => $optional];
    }

    /** The template an embed writes in place. The search is done once for a module, which may have many. */
    public static function embedded(ModuleNode $module, EmbedNode $embed): ?ModuleNode
    {
        self::$embedded ??= new \WeakMap();
        if (!isset(self::$embedded[$module])) {
            $byIndex = [];
            foreach ($module->getAttribute('embedded_templates') as $embedded) {
                $byIndex[$embedded->getAttribute('index')] = $embedded;
            }
            self::$embedded[$module] = $byIndex;
        }
        return self::$embedded[$module][$embed->getAttribute('index')] ?? null;
    }

    /** The line a target is reported on. */
    public static function lineOf(Node $target): int
    {
        return max(1, $target->getTemplateLine());
    }

    /**
     * The same step twice on a line is one, and always runs if either does. Steps in different blocks,
     * or in one and outside any, stay apart.
     *
     * @param 'extends'|'include'|'block'|'use'|'embed'|'has block'|'import' $kind
     * @param array<string, true> $replaces
     * @param ?int $embed which of the template's embeds it is, or is in
     */
    private function add(
        string $kind,
        Node $target,
        bool $optional,
        bool $conditional,
        bool $inBlock,
        ?string $block,
        array $replaces = [],
        ?int $embed = null,
    ): void {
        $name = StyleCalls::constant($target);
        $line = self::lineOf($target);
        // With numbers for what is the same in many steps, and may be large.
        $number = $block === null ? null : $this->blockNumbers[$block] ??= count($this->blockNumbers);
        $key = serialize([$kind, $name, $line, $optional, $inBlock, $number, $embed]);
        $this->found[$key] = [
            'kind' => $kind,
            'target' => $name,
            'line' => $line,
            'optional' => $optional,
            'conditional' => $conditional && ($this->found[$key]['conditional'] ?? true),
            'inBlock' => $inBlock,
            'block' => $block,
            'replaces' => $replaces,
            'embed' => $embed,
        ];
    }
}
