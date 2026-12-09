<?php

declare(strict_types=1);

namespace Thallo\Render;

use Twig\Markup;

/**
 * What `style_element()` returns: the element's whole attribute set, as Markup (custom style values
 * spec §3.4). It also answers what the older pair would have written for the same target —
 * `classes` as `style_classes(target, over)` and `attrs` as `style_attrs(target)` — so a template
 * that hands its elements to a partial can still hand an older override of that partial the keys
 * it reads (`card_attrs: el.attrs`) without calling `style_classes()`, which would leave the target
 * unable to take custom values. Neither carries a custom value, as `style_classes()` never does.
 *
 * Both are worked out on first read, while the block is rendering: most elements never need them.
 */
final class StyleElementMarkup extends Markup
{
    private ?string $classes = null;
    private ?Markup $attrs = null;

    /**
     * @param \Closure(): string $classesOf
     * @param \Closure(): string $attrsOf
     */
    public function __construct(
        string $content,
        private readonly \Closure $classesOf,
        private readonly \Closure $attrsOf,
    ) {
        parent::__construct($content, 'UTF-8');
    }

    /** The class suffix `style_classes()` gives the target: leading space, no custom classes. */
    public function classes(): string
    {
        return $this->classes ??= ($this->classesOf)();
    }

    /** The attributes `style_attrs()` gives the target, safe to print. */
    public function attrs(): Markup
    {
        return $this->attrs ??= new Markup(($this->attrsOf)(), 'UTF-8');
    }
}
