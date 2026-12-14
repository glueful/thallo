<?php

declare(strict_types=1);

namespace Thallo\Render\Http;

/** Confirms a review of going back to a theme's previous version. Doc-only, as {@see TemplateSaveBody} is. */
final class ThemeRestoreBody
{
    public function __construct(
        public readonly string $review,
        public readonly bool $live = false,
    ) {
    }
}
