<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

use Thallo\Contracts\Delivery\PreviewThemeValidator;
use Thallo\Render\ThemeConfigError;
use Thallo\Render\Themes\Store\ThemeResolver;

/**
 * The themes an operator may switch to, each with its {@see ThemeCard}: the pack's `default`
 * first, then every app theme the validator accepts — the same set and order as the switcher
 * always offered. A directory that is not a loadable theme has no card, and so no
 * screenshot the site would serve.
 */
final class ThemeGallery
{
    private readonly ThemeResolver $themes;

    public function __construct(
        string $appThemesDir,
        string $packThemesDir,
        private readonly PreviewThemeValidator $validator,
        ?ThemeResolver $themes = null,
    ) {
        $this->themes = $themes ?? new ThemeResolver($appThemesDir, $packThemesDir);
    }

    /** @return list<ThemeCard> */
    public function cards(): array
    {
        try {
            $names = $this->themes->names();
        } catch (ThemeConfigError) {
            // The records cannot be read, so no site theme can be told from one a record hides.
            $names = ['default'];
        }
        return array_values(array_filter(array_map(fn (string $name): ?ThemeCard => $this->card($name), $names)));
    }

    /**
     * One selectable theme's card; null for anything the validator does not accept.
     *
     * @param ?string $revision of the version it had under that revision; null = the one served now
     */
    public function card(string $name, ?string $revision = null): ?ThemeCard
    {
        $theme = match (true) {
            !$this->validator->isValidTheme($name) => null,
            $revision !== null => $this->themes->resolveRevision($name, $revision),
            default => $this->themes->resolve($name),
        };
        return $theme === null ? null : ThemeCard::fromDir($name, $theme->dir, $theme->revision);
    }
}
