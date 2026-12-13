<?php

declare(strict_types=1);

namespace Thallo\Render\Http;

/** Confirms a review of replacing a theme. Doc-only, for the OpenAPI document ({@see TemplateSaveBody}). */
final class ThemeReplaceBody
{
    public function __construct(
        public readonly string $review,
        public readonly bool $trust,
        public readonly bool $live = false,
    ) {
    }
}
