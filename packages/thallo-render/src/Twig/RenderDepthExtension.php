<?php

declare(strict_types=1);

namespace Thallo\Render\Twig;

use Twig\Error\RuntimeError;
use Twig\Extension\AbstractExtension;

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
            $round = [...array_slice($this->stack, 1 - self::NAMED), $what];
            throw new RuntimeError(
                "The template nests more than {$this->limit} deep: " . implode(' > ', $round),
            );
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
}
