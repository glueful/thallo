<?php

declare(strict_types=1);

namespace Thallo\Render\Http;

/** The review of what goes into a theme's zip. Doc-only, for the OpenAPI document ({@see TemplateSaveBody}). */
final class ThemeExportBody
{
    public function __construct(
        public readonly string $review,
    ) {
    }
}
