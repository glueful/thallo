<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Check;

use Thallo\Render\Templates\StyleCalls;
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
 * `{% block %}`, which a template that extends, embeds or uses this one may replace.
 *
 * @phpstan-type Dependency array{
 *   kind:'extends'|'include'|'block'|'use'|'embed'|'has block'|'import',
 *   target:?string, line:int, optional:bool, conditional:bool, inBlock:bool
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
        $this->found = [];
        $this->module($module, false, false);
        $found = array_values($this->found);
        usort($found, static fn (array $a, array $b): int => $a['line'] <=> $b['line']);
        return $found;
    }

    /** Null for a source that does not parse: TemplateLinter reports it. */
    public function parse(string $source, string $name): ?ModuleNode
    {
        $env = new Environment(new ArrayLoader([]), ['autoescape' => 'html']);
        $env->addExtension($this->extension);
        try {
            return $env->parse($env->tokenize(new Source($source, $name)));
        } catch (SyntaxError) {
            return null;
        }
    }

    /** @param EmbedNode|null $embed the tag that wrote this module in place */
    private function module(ModuleNode $module, bool $conditional, bool $inBlock, ?EmbedNode $embed = null): void
    {
        if ($module->hasNode('parent')) {
            $optional = $embed !== null && $embed->getAttribute('ignore_missing') === true;
            $kind = $embed === null ? 'extends' : 'embed';
            $this->add($kind, $module->getNode('parent'), $optional, $conditional, $inBlock);
        }
        foreach ($module->getNode('traits') as $trait) {
            $this->add('use', $trait->getNode('template'), false, $conditional, $inBlock);
        }
        $drawn = [];
        foreach (['parent', 'body', 'macros'] as $part) {
            if ($module->hasNode($part)) {
                $this->walk($module->getNode($part), $conditional, $inBlock, $module, $drawn);
            }
        }
        // Not drawn here: whether they are is the parent's to say.
        foreach ($module->getNode('blocks') as $name => $block) {
            if (!isset($drawn[$name])) {
                $this->drawBlock((string) $name, true, $module, $drawn);
            }
        }
    }

    /** @param array<string, array<int, true>> $drawn the module's blocks already walked, by `conditional` */
    private function walk(Node $node, bool $conditional, bool $inBlock, ModuleNode $module, array &$drawn): void
    {
        if ($node instanceof EmbedNode) {
            $embedded = self::embedded($module, $node);
            if ($embedded !== null) {
                $this->module($embedded, $conditional, $inBlock, $node);
            }
        } elseif ($node instanceof IncludeNode) {
            $optional = $node->getAttribute('ignore_missing') === true;
            $this->add('include', $node->getNode('expr'), $optional, $conditional, $inBlock);
        } elseif ($node instanceof FunctionExpression && $node->getAttribute('name') === 'include') {
            $this->includeFunction($node, $conditional, $inBlock);
        } elseif ($node instanceof ImportNode) {
            $from = $node->getNode('expr');
            if (!$from instanceof ContextVariable || $from->getAttribute('name') !== '_self') {
                $this->add('import', $from, false, $conditional, $inBlock);
            }
        } elseif ($node instanceof BlockReferenceExpression && $node->hasNode('template')) {
            $kind = $node->isDefinedTestEnabled() ? 'has block' : 'block';
            $this->add($kind, $node->getNode('template'), false, true, $inBlock);
        } elseif ($node instanceof BlockReferenceExpression && !$node->isDefinedTestEnabled()) {
            // `block('a') is defined` draws nothing.
            $this->drawBlock((string) StyleCalls::constant($node->getNode('name')), $conditional, $module, $drawn);
        } elseif ($node instanceof BlockReferenceNode) {
            $this->drawBlock((string) $node->getAttribute('name'), $conditional, $module, $drawn);
        }
        $conditional = $conditional || in_array($node::class, self::CONDITIONAL, true);
        foreach ($node as $child) {
            $this->walk($child, $conditional, $inBlock, $module, $drawn);
        }
    }

    /**
     * Twig keeps a block's body apart from the place that draws it, which is what decides whether
     * the body always runs.
     *
     * @param array<string, array<int, true>> $drawn
     */
    private function drawBlock(string $name, bool $conditional, ModuleNode $module, array &$drawn): void
    {
        $blocks = $module->getNode('blocks');
        if ($blocks->hasNode($name) && !isset($drawn[$name][(int) $conditional])) {
            $drawn[$name][(int) $conditional] = true;
            $this->walk($blocks->getNode($name), $conditional, true, $module, $drawn);
        }
    }

    private function includeFunction(FunctionExpression $node, bool $conditional, bool $inBlock): void
    {
        ['target' => $target, 'optional' => $optional] = self::included($node);
        $this->add('include', $target, $optional, $conditional, $inBlock);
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
     * The same step twice on a line is one, and always runs if either does. One in a block and one
     * outside stay two.
     *
     * @param 'extends'|'include'|'block'|'use'|'embed'|'has block'|'import' $kind
     */
    private function add(string $kind, Node $target, bool $optional, bool $conditional, bool $inBlock): void
    {
        $name = StyleCalls::constant($target);
        $line = self::lineOf($target);
        $key = serialize([$kind, $name, $line, $optional, $inBlock]);
        $this->found[$key] = [
            'kind' => $kind,
            'target' => $name,
            'line' => $line,
            'optional' => $optional,
            'conditional' => $conditional && ($this->found[$key]['conditional'] ?? true),
            'inBlock' => $inBlock,
        ];
    }
}
