<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Check;

use Thallo\Render\Templates\StyleCalls;
use Thallo\Render\Templates\TemplatePolicy;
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
 * It starts from the templates the site asks for by name and follows only what always runs: a block as
 * the page has it, not as its layout does where the page replaces it, and nothing in a condition. So a
 * template that no page leads to counts as not drawn: it may be a leftover, and a block of the page
 * builder is drawn only where somebody put it. Nor does it go into a template the pack has too, which
 * is there for the pack's own pages.
 *
 * @phpstan-type Step array{
 *   kind:'need'|'block'|'parent', name:?string, line:int, optional:bool, draws:bool, with:?Outline
 * }
 * @phpstan-type Outline array{id:string, file:string, parent:?Step, sections:array<string, list<Step>>}
 */
final class DrawnTemplates
{
    /** What the site asks for itself (RenderController, SearchPageController). */
    private const PAGES = '#\A(?:(?:404|archive|entry|error|index|listing|terms)'
        . '|(?:entry|terms|listing|archive)/[^/]+|layouts/(?:entry|listing|archive)|search/results)\.twig\z#';

    /** @var array<string, true> */
    private array $found = [];

    /** @var list<Outline> */
    private array $queue = [];

    /** @var array<string, true> by the id of what was ever in the queue */
    private array $seen = [];

    public function __construct(private readonly TemplateDependencies $dependencies)
    {
    }

    /** @return array<string, true> by {@see key()} */
    public function needsOfSwitchedOffPacks(TemplateLayers $layers): array
    {
        $this->found = [];
        $this->queue = [];
        $this->seen = [];
        foreach ($layers->names() as $name) {
            if (preg_match(self::PAGES, $name) === 1) {
                $this->add($name, $layers);
            }
        }
        // It grows on the way.
        for ($i = 0; $i < count($this->queue); $i++) {
            $this->draw($this->queue[$i], $layers);
        }
        return $this->found;
    }

    public static function key(string $file, int $line, string $target): string
    {
        return "{$file}:{$line}:{$target}";
    }

    private function add(string $name, TemplateLayers $layers): void
    {
        if (!isset($this->seen[$name])) {
            $this->seen[$name] = true;
            $outline = $this->outlineOf($name, $layers);
            if ($outline !== null) {
                $this->queue[] = $outline;
            }
        }
    }

    /** @return Outline|null null for one that is not looked into */
    private function outlineOf(string $name, TemplateLayers $layers): ?array
    {
        if (isset(TemplatePolicy::DISK_ONLY_TEMPLATES[$name]) || $layers->switchedOffPackWith($name) !== null) {
            return null;
        }
        $template = $layers->get($name);
        $module = $template === null ? null : $this->dependencies->parse($template['source'], $name);
        return $module === null ? null : self::outline($module, $name, $name);
    }

    /** @param Outline $page */
    private function draw(array $page, TemplateLayers $layers): void
    {
        $chain = [$page];
        $ids = [$page['id'] => true];
        for ($last = $page; $last['parent'] !== null; $last = $next) {
            $parent = $this->settle($last['file'], $last['parent'], $layers);
            $next = $parent === null || isset($ids[$parent]) ? null : $this->outlineOf($parent, $layers);
            if ($next === null) {
                break;
            }
            $ids[$parent] = true;
            $chain[] = $next;
        }
        $done = [];
        foreach (array_keys($chain) as $i) {
            $this->section($chain, $i, '', $layers, $done);
        }
    }

    /**
     * @param non-empty-list<Outline> $chain a page, its parent, and so on
     * @param array<string, true> $done
     */
    private function section(array $chain, int $i, string $section, TemplateLayers $layers, array &$done): void
    {
        if (isset($done["{$i}:{$section}"])) {
            return;
        }
        $done["{$i}:{$section}"] = true;
        foreach ($chain[$i]['sections'][$section] ?? [] as $step) {
            if ($step['with'] !== null) {
                if (!isset($this->seen[$step['with']['id']])) {
                    $this->seen[$step['with']['id']] = true;
                    $this->queue[] = $step['with'];
                }
            } elseif ($step['kind'] === 'need') {
                $target = $this->settle($chain[$i]['file'], $step, $layers);
                if ($target !== null && $step['draws']) {
                    $this->add($target, $layers);
                }
            } else {
                // The page's own block counts before its parent's; `parent()` is the next one's.
                $block = $step['kind'] === 'parent' ? $section : (string) $step['name'];
                for ($j = $step['kind'] === 'parent' ? $i + 1 : 0; $j < count($chain); $j++) {
                    if ($block !== '' && isset($chain[$j]['sections'][$block])) {
                        $this->section($chain, $j, $block, $layers, $done);
                        break;
                    }
                }
            }
        }
    }

    /**
     * Notes a target that a switched-off pack would supply.
     *
     * @param Step $need
     * @return ?string the name of the target; null when it is not there
     */
    private function settle(string $file, array $need, TemplateLayers $layers): ?string
    {
        $target = $need['name'];
        if ($target === null) {
            return null;
        }
        if ($layers->exists($target)) {
            return $layers->canonical($target);
        }
        if (!$need['optional'] && $layers->switchedOffPackWith($target) !== null) {
            $this->found[self::key($file, $need['line'], $target)] = true;
        }
        return null;
    }

    /** @return Outline what always runs in a template: outside its blocks (''), and in each of them */
    private static function outline(ModuleNode $module, string $file, string $id, bool $optional = false): array
    {
        $sections = ['' => []];
        foreach ($module->getNode('traits') as $trait) {
            $sections[''][] = self::need($trait->getNode('template'));
        }
        self::walk($module->getNode('body'), $module, $file, $sections['']);
        foreach ($module->getNode('blocks') as $name => $block) {
            $sections[(string) $name] = [];
            self::walk($block, $module, $file, $sections[(string) $name]);
        }
        return [
            'id' => $id,
            'file' => $file,
            'parent' => $module->hasNode('parent') ? self::need($module->getNode('parent'), $optional) : null,
            'sections' => $sections,
        ];
    }

    /** @param list<Step> $steps */
    private static function walk(Node $node, ModuleNode $module, string $file, array &$steps): void
    {
        if (in_array($node::class, TemplateDependencies::CONDITIONAL, true)) {
            return;
        }
        if ($node instanceof EmbedNode) {
            foreach ($module->getAttribute('embedded_templates') as $embedded) {
                $index = $embedded->getAttribute('index');
                if ($index === $node->getAttribute('index')) {
                    $with = self::outline(
                        $embedded,
                        $file,
                        "{$file}#{$index}",
                        $node->getAttribute('ignore_missing') === true,
                    );
                    $steps[] = ['with' => $with] + self::step('need');
                }
            }
        } elseif ($node instanceof IncludeNode) {
            $steps[] = self::need($node->getNode('expr'), $node->getAttribute('ignore_missing') === true, true);
        } elseif ($node instanceof FunctionExpression && $node->getAttribute('name') === 'include') {
            ['target' => $target, 'optional' => $optional] = TemplateDependencies::included($node);
            $steps[] = self::need($target, $optional, true);
        } elseif ($node instanceof ImportNode) {
            $from = $node->getNode('expr');
            if (!$from instanceof ContextVariable) {
                $steps[] = self::need($from);
            }
        } elseif ($node instanceof BlockReferenceExpression && !$node->isDefinedTestEnabled()) {
            $steps[] = $node->hasNode('template')
                ? self::need($node->getNode('template'))
                : self::step('block', StyleCalls::constant($node->getNode('name')));
        } elseif ($node instanceof BlockReferenceNode) {
            $steps[] = self::step('block', (string) $node->getAttribute('name'));
        } elseif ($node instanceof ParentExpression) {
            $steps[] = self::step('parent');
        }
        foreach ($node as $child) {
            self::walk($child, $module, $file, $steps);
        }
    }

    /**
     * @param bool $draws whether the target is drawn, and not only taken macros or a block from
     * @return Step
     */
    private static function need(Node $target, bool $optional = false, bool $draws = false): array
    {
        return [
            'line' => TemplateDependencies::lineOf($target),
            'optional' => $optional,
            'draws' => $draws,
        ] + self::step('need', StyleCalls::constant($target));
    }

    /**
     * @param 'need'|'block'|'parent' $kind
     * @return Step
     */
    private static function step(string $kind, ?string $name = null): array
    {
        return [
            'kind' => $kind,
            'name' => $name,
            'line' => 1,
            'optional' => false,
            'draws' => false,
            'with' => null,
        ];
    }
}
