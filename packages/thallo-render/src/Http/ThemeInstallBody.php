<?php

declare(strict_types=1);

namespace Thallo\Render\Http;

/** Confirms a review of installing a theme. Doc-only, for the OpenAPI document ({@see TemplateSaveBody}). */
final class ThemeInstallBody
{
    public function __construct(
        public readonly string $review,
        public readonly bool $trust,
        public readonly bool $live = false,
        /** @var ?string The search whose complete list of content that visitors lose is confirmed. */
        public readonly ?string $hide_blocks = null,
    ) {
    }
}
