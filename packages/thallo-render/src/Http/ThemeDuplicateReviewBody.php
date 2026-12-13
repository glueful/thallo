<?php

declare(strict_types=1);

namespace Thallo\Render\Http;

/** The theme to copy, and the name of the copy. Doc-only, for the OpenAPI document ({@see TemplateSaveBody}). */
final class ThemeDuplicateReviewBody
{
    public function __construct(
        public readonly string $from,
        public readonly string $name,
    ) {
    }
}
