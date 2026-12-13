<?php

declare(strict_types=1);

namespace Thallo\Render\Http;

/** The name to install an upload under. Doc-only, for the OpenAPI document ({@see TemplateSaveBody}). */
final class ThemeReviewBody
{
    public function __construct(
        public readonly string $name,
    ) {
    }
}
