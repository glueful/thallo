<?php

declare(strict_types=1);

namespace Thallo\Render\Twig;

use Twig\Error\RuntimeError;
use Twig\Extension\AbstractExtension;
use Twig\Template;

/**
 * Stops a template that never ends: a render may nest this many templates, blocks and macros and
 * no more, and the error names the ones going round. Registered by TwigFactory as an extension of
 * its own, never through RenderContextExtension: TemplateLinter parses with that one and refuses
 * node classes it does not know.
 */
final class RenderDepthExtension extends AbstractExtension
{
    public const LIMIT = 128;

    /** How many of the innermost names the error lists. */
    private const NAMED = 6;

    /** @var list<string> what is being rendered, outermost first */
    private array $stack = [];

    /** @var list<string> the parents followed one from another, without drawing any */
    private array $parents = [];

    /** The parent last answered: asking it for its own goes one further along the same chain. */
    private ?Template $lastParent = null;

    public function __construct(private readonly int $limit = self::LIMIT)
    {
    }

    public function getNodeVisitors(): array
    {
        return [new RenderDepthNodeVisitor()];
    }

    /** Called by compiled templates. A refused entry is not counted, so it needs no leave(). */
    public function enter(string $what): void
    {
        if (count($this->stack) >= $this->limit) {
            $this->refuse([...$this->stack, $what]);
        }
        $this->stack[] = $what;
    }

    public function leave(): void
    {
        array_pop($this->stack);
    }

    public function depth(): int
    {
        return count($this->stack);
    }

    /**
     * A template's parent, for the getParent() GuardedParentNode writes. Twig looks for a block or
     * a macro from parent to parent, recursively or in a loop, without drawing any of them, so
     * nothing is entered: a circle of parents shows only as a chain that goes on too long.
     *
     * @param \Closure(): (Template|false) $find
     */
    public function parentOf(Template $template, \Closure $find): Template|false
    {
        $name = $template->getTemplateName();
        $parents = $template === $this->lastParent ? $this->parents : [];
        $this->lastParent = null;
        $this->parents = [];
        if (count($parents) >= $this->limit) {
            $this->refuse([...$parents, $name]);
        }
        // A parent chosen by an expression can itself need this template's parent.
        $this->enter($name);
        try {
            $parent = $find();
        } finally {
            $this->leave();
        }
        if ($parent !== false) {
            $this->lastParent = $parent;
            $this->parents = [...$parents, $name];
        }
        return $parent;
    }

    /** @param list<string> $names outermost first */
    private function refuse(array $names): never
    {
        $round = array_slice($names, -self::NAMED);
        if (count($round) < count($names)) {
            array_unshift($round, '...');
        }
        throw new RuntimeError("The template nests more than {$this->limit} deep: " . implode(' > ', $round));
    }
}
