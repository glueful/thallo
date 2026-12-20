<?php

declare(strict_types=1);

namespace Thallo\Contracts\ThemeBlocks;

/**
 * Something chosen for a theme's zip is not there, or may not be read by whoever asks. Which one is not said: to
 * somebody without the right, a page that exists and one that does not must look the same.
 */
final class NothingToExport extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('Something that was chosen is not there any more, or you may not read it.');
    }
}
