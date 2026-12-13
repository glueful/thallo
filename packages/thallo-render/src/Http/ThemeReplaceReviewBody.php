<?php

declare(strict_types=1);

namespace Thallo\Render\Http;

/** The upload to put in a theme's place. Doc-only, for the OpenAPI document ({@see TemplateSaveBody}). */
final class ThemeReplaceReviewBody
{
    public function __construct(
        public readonly string $upload,
    ) {
    }
}
