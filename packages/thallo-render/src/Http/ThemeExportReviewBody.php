<?php

declare(strict_types=1);

namespace Thallo\Render\Http;

/**
 * The pages and blocks chosen for the zip of the theme in effect. Doc-only, for the OpenAPI document
 * ({@see TemplateSaveBody}).
 */
final class ThemeExportReviewBody
{
    /**
     * @param list<array{uuid: string, locale: string, name: string, label: string}> $pages
     * @param list<string> $blocks
     * @param list<string> $without_pictures
     */
    public function __construct(
        /** @var list<array<string,string>> Each `{uuid, locale, name, label}`: a page and the page file it becomes. */
        public readonly array $pages = [],
        /** @var list<string> The names of the site's own blocks. */
        public readonly array $blocks = [],
        /** @var bool Whether the Theme editor's changes of this workspace go in. */
        public readonly bool $overrides = false,
        /** @var list<string> Pictures of the pages, by their id, that are left out as placeholders. */
        public readonly array $without_pictures = [],
    ) {
    }
}
