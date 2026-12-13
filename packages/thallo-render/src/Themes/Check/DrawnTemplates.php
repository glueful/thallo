<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Check;

use Thallo\Render\Templates\StyleCalls;
use Thallo\Render\Twig\RenderDepthExtension;
use Twig\Node\BlockReferenceNode;
use Twig\Node\EmbedNode;
use Twig\Node\Expression\BlockReferenceExpression;
use Twig\Node\Expression\FunctionExpression;
use Twig\Node\Expression\ParentExpression;
use Twig\Node\Expression\Variable\ContextVariable;
use Twig\Node\ImportNode;
use Twig\Node\IncludeNode;
use Twig\Node\ModuleNode;
use Twig\Node\Node;

/**
 * Where a page that the site draws always needs a template of a pack that is switched off, so that it
 * fails until the pack is on.
 *
 * It starts from the few templates that nearly every site draws and follows only what always runs: a
 * block as the page has it, not as its layout does where the page replaces it, and nothing in a
 * condition. One of the few, `entry.twig`, is never drawn on a site where every content type has its
 * own `entry/{type}.twig` or a saved layout (drawn by `layouts/entry.twig`); it counts as drawn there
 * too. Every other template counts as not drawn. One for a content type may be for a type the site does
 * not have, a layout for one nobody made, and a block of the page builder is drawn only where somebody
 * put it. The list is short because a wrong refusal is worse than a missed one: it keeps a theme that
 * works from being used. Nor does it go into a template the pack has too, which is there for its own
 * pages.
 *
 * The theme may be an upload nobody has checked, so what a template needs is settled once, whichever
 * pages lead to it. Only its blocks are gone through for each page, which may replace them, and that
 * ends at a limit; what is not reached by then counts as not drawn.
 *
 * @phpstan-type Need array{name:?string, line:int, optional:bool, draws:bool}
 * @phpstan-type Section array{needs:list<Need>, embeds:list<Outline>, blocks:array<string, true>, parent:bool}
 * @phpstan-type Outline array{
 *   id:string, file:string, parent:?Need, uses:bool, sections:array<string, Section>
 * }
 */
final class DrawnTemplates
{
    private const PAGES = ['index.twig', 'entry.twig', '404.twig', 'error.twig'];

    private const MOST_BLOCKS = 1_000_000;

    private int $blocks = 0;

    /** @var array<string, true> */
    private array $found = [];

    /** @var list<Outline> */
    private array $queue = [];

    /** @var array<string, true> by the id of what was ever in the queue */
    private array $seen = [];

    /** @var array<string, true> the sections whose own needs are settled, which are the same on any page */
    private array $settled = [];

    /** @param array<string, Outline> $outlines every template that parses, by name ({@see outline()}) */
    public function __construct(
        private readonly TemplateLayers $layers,
        private readonly array $outlines,
        private readonly int $mostBlocks = self::MOST_BLOCKS,
    ) {
    }

    /** @return array<string, true> by {@see key()} */
    public function needsOfSwitchedOffPacks(): array
    {
        $this->found = $this->queue = $this->seen = $this->settled = [];
        $this->blocks = 0;
        foreach (self::PAGES as $name) {
            $this->add($name);
        }
        // It grows on the way.
        for ($i = 0; $i < count($this->queue) && $this->blocks < $this->mostBlocks; $i++) {
            $this->draw($this->queue[$i]);
        }
        return $this->found;
    }

    public static function key(string $file, int $line, string $target): string
    {
        return "{$file}:{$line}:{$target}";
    }

    private function add(string $name): void
    {
        if (!isset($this->seen[$name])) {
            $this->seen[$name] = true;
            $outline = $this->outlineOf($name);
            if ($outline !== null) {
                $this->queue[] = $outline;
            }
        }
    }

    /** @return Outline|null null for one that is not looked into */
    private function outlineOf(string $name): ?array
    {
        return $this->layers->switchedOffPackWith($name) !== null ? null : $this->outlines[$name] ?? null;
    }

    /** @param Outline $page */
    private function draw(array $page): void
    {
        $chain = [];
        $next = $page;
        // The renderer stops a page that is deeper.
        while ($next !== null && count($chain) < RenderDepthExtension::LIMIT) {
            if ($next['uses']) {
                return; // `use` brings blocks too, and which ones is not worked out here
            }
            $chain[] = $next;
            $target = $next['parent']['name'] ?? null;
            $next = $target !== null && $this->layers->exists($target)
                ? $this->outlineOf($this->layers->canonical($target))
                : null;
        }
        $having = [];
        foreach ($chain as $i => $outline) {
            if ($outline['parent'] !== null) {
                $this->settle($outline['file'], $outline['parent']);
            }
            $this->blocks += count($outline['sections']);
            foreach ($outline['sections'] as $block => $section) {
                $having[$block][] = $i;
            }
        }
        $done = [];
        foreach (array_keys($chain) as $i) {
            $this->section($chain, $having, $i, '', $done);
        }
    }

    /**
     * @param non-empty-list<Outline> $chain a page, its parent, and so on
     * @param array<string, list<int>> $having which of them have a block, in that order
     * @param array<string, true> $done
     */
    private function section(array $chain, array $having, int $i, string $name, array &$done): void
    {
        if (isset($done["{$i}:{$name}"])) {
            return;
        }
        $done["{$i}:{$name}"] = true;
        ['id' => $id, 'file' => $file, 'sections' => [$name => $section]] = $chain[$i];
        if (!isset($this->settled["{$id}:{$name}"])) {
            $this->settled["{$id}:{$name}"] = true;
            foreach ($section['needs'] as $need) {
                $target = $this->settle($file, $need);
                if ($target !== null && $need['draws']) {
                    $this->add($target);
                }
            }
            array_push($this->queue, ...$section['embeds']);
        }
        // The page's own block counts before its parent's; `parent()` is the next one's.
        foreach ($section['blocks'] as $block => $true) {
            if ($block !== '' && isset($having[$block])) {
                $this->section($chain, $having, $having[$block][0], (string) $block, $done);
            }
        }
        if ($section['parent'] && $name !== '') {
            $next = $having[$name][(int) array_search($i, $having[$name], true) + 1] ?? null;
            if ($next !== null) {
                $this->section($chain, $having, $next, $name, $done);
            }
        }
    }

    /**
     * Notes a target that a switched-off pack would supply.
     *
     * @param Need $need
     * @return ?string the name of the target; null when it is not there
     */
    private function settle(string $file, array $need): ?string
    {
        $target = $need['name'];
        if ($target === null) {
            return null;
        }
        if ($this->layers->exists($target)) {
            return $this->layers->canonical($target);
        }
        if (!$need['optional'] && $this->layers->switchedOffPackWith($target) !== null) {
            $this->found[self::key($file, $need['line'], $target)] = true;
        }
        return null;
    }

    /**
     * What always runs in a template: outside its blocks (''), and in each of them.
     *
     * @param ?string $id for a template written in place, which is in the same file
     * @return Outline
     */
    public static function outline(
        ModuleNode $module,
        string $file,
        ?string $id = null,
        bool $optional = false,
    ): array {
        $sections = ['' => self::sectionOf($module->getNode('body'), $module, $file)];
        foreach ($module->getNode('blocks') as $name => $block) {
            $sections[(string) $name] = self::sectionOf($block, $module, $file);
        }
        return [
            'id' => $id ?? $file,
            'file' => $file,
            'parent' => $module->hasNode('parent') ? self::need($module->getNode('parent'), $optional) : null,
            'uses' => count($module->getNode('traits')) > 0,
            'sections' => $sections,
        ];
    }

    /** @return Section */
    private static function sectionOf(Node $node, ModuleNode $module, string $file): array
    {
        $section = ['needs' => [], 'embeds' => [], 'blocks' => [], 'parent' => false];
        self::walk($node, $module, $file, $section);
        return $section;
    }

    /** @param Section $section */
    private static function walk(Node $node, ModuleNode $module, string $file, array &$section): void
    {
        if (in_array($node::class, TemplateDependencies::CONDITIONAL, true)) {
            return;
        }
        if ($node instanceof EmbedNode) {
            $embedded = TemplateDependencies::embedded($module, $node);
            if ($embedded !== null) {
                $id = "{$file}#{$node->getAttribute('index')}";
                $optional = $node->getAttribute('ignore_missing') === true;
                $section['embeds'][] = self::outline($embedded, $file, $id, $optional);
            }
        } elseif ($node instanceof IncludeNode) {
            $optional = $node->getAttribute('ignore_missing') === true;
            $section['needs'][] = self::need($node->getNode('expr'), $optional, true);
        } elseif ($node instanceof FunctionExpression && $node->getAttribute('name') === 'include') {
            ['target' => $target, 'optional' => $optional] = TemplateDependencies::included($node);
            $section['needs'][] = self::need($target, $optional, true);
        } elseif ($node instanceof ImportNode) {
            $from = $node->getNode('expr');
            if (!$from instanceof ContextVariable) {
                $section['needs'][] = self::need($from);
            }
        } elseif ($node instanceof BlockReferenceExpression && !$node->isDefinedTestEnabled()) {
            if ($node->hasNode('template')) {
                $section['needs'][] = self::need($node->getNode('template'));
            } else {
                $section['blocks'][(string) StyleCalls::constant($node->getNode('name'))] = true;
            }
        } elseif ($node instanceof BlockReferenceNode) {
            $section['blocks'][(string) $node->getAttribute('name')] = true;
        } elseif ($node instanceof ParentExpression) {
            $section['parent'] = true;
        }
        foreach ($node as $child) {
            self::walk($child, $module, $file, $section);
        }
    }

    /**
     * @param bool $draws whether the target is drawn, and not only taken macros or a block from
     * @return Need
     */
    private static function need(Node $target, bool $optional = false, bool $draws = false): array
    {
        return [
            'name' => StyleCalls::constant($target),
            'line' => TemplateDependencies::lineOf($target),
            'optional' => $optional,
            'draws' => $draws,
        ];
    }
}
