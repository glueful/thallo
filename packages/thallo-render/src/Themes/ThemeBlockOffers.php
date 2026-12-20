<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

use Thallo\Contracts\ThemeBlocks\ThemeBlockOffer;
use Thallo\Contracts\Themes\UndrawnBlocks;
use Thallo\Render\ThemeConfigError;
use Thallo\Render\Themes\Store\ThemeResolver;

/** Over {@see ThemeUndrawnBlocks}, which asks for the templates as the site does. */
final class ThemeBlockOffers implements ThemeBlockOffer
{
    /** @param \Closure(): string $workspace the uuid of the one in context; '' on a single site */
    public function __construct(
        private readonly UndrawnBlocks $undrawn,
        private readonly ThemeResolver $themes,
        private readonly \Closure $workspace,
    ) {
    }

    public function isDrawn(string $slug): bool
    {
        return $this->drawnAmong([$slug]) === [$slug];
    }

    public function drawnAmong(array $slugs): array
    {
        if ($slugs === []) {
            return [];
        }
        // A theme whose record is broken: nothing is hidden for that, the site says so on every page.
        $undrawn = $this->undrawn->among(($this->workspace)(), $slugs) ?? [];
        return array_values(array_diff($slugs, $undrawn));
    }

    public function themeLabel(string $theme): string
    {
        try {
            $dir = $this->themes->resolve($theme)?->dir;
        } catch (ThemeConfigError) {
            $dir = null;
        }
        return $dir === null ? $theme : ThemeCard::fromDir($theme, $dir)->toArray()['title'] ?? $theme;
    }
}
