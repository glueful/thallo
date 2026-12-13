<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Store;

/** A deleted theme's files stay for now: another theme has a part of itself in them ({@see ThemeLinks}). */
final class ThemeFilesNeeded extends \RuntimeException
{
    /** @param list<string> $by a sentence for each, for the owner */
    public function __construct(string $name, public readonly array $by)
    {
        parent::__construct("The files of {$name} may still be needed. " . implode(' ', $by));
    }
}
