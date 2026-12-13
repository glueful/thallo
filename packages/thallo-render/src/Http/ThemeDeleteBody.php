<?php

declare(strict_types=1);

namespace Thallo\Render\Http;

/** Confirms a review of deleting a theme. Doc-only, for the OpenAPI document ({@see TemplateSaveBody}). */
final class ThemeDeleteBody
{
    public function __construct(
        public readonly string $review,
    ) {
    }
}
