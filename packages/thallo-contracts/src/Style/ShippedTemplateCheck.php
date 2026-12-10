<?php

declare(strict_types=1);

namespace Thallo\Contracts\Style;

/**
 * Whether a block renders with the template this release ships and verifies (overlay control
 * spec, Part 3): a settings conversion moves a block's Content fields into its style only where
 * the template drawing it is known to read the style. The answer is for the workspace in context
 * when it is asked, and it comes from bytes, never from reading the template's source.
 */
interface ShippedTemplateCheck
{
    /**
     * True only when the active theme resolves `blocks/<slug>.twig` to the default theme's shipped
     * file, byte for byte, and no active override of that path exists for the active theme.
     */
    public function isShippedTemplate(string $blockSlug): bool;
}
