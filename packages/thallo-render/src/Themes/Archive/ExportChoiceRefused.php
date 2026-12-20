<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Archive;

/**
 * What was chosen for a theme's zip cannot go into it, for a reason the owner can act on. Only this is said to
 * them: any other exception while the zip is made is not about their choice.
 */
final class ExportChoiceRefused extends \InvalidArgumentException
{
    /** @param list<string> $blocks each block, as it is to be named */
    public static function noTemplate(array $blocks): self
    {
        return new self(
            'The theme has no template for ' . implode(', ', $blocks) . ' that its zip can hold. A block goes into '
                . 'its zip only with one, and a link to a file is not one.',
        );
    }
}
