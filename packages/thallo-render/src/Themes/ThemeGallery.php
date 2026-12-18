<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

use Thallo\Contracts\Delivery\PreviewThemeValidator;
use Thallo\Contracts\ThemeBlocks\BlockDefinition;
use Thallo\Contracts\ThemeBlocks\ThemeBlockRepairs;
use Thallo\Contracts\ThemeBlocks\ThemePartsReader;
use Thallo\Contracts\ThemeBlocks\ThemePartsStatus;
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
        private readonly ?ThemePartsStatus $status = null,
        private readonly ?ThemePartsReader $parts = null,
        /** @var ?\Closure(): ThemeBlockRepairs what keeps the live theme from bringing its blocks */
        private readonly ?\Closure $repairs = null,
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

    /** @return list<string> the names of the themes with a card */
    public function names(): array
    {
        return array_map(static fn (ThemeCard $card): string => $card->toArray()['name'], $this->cards());
    }

    /**
     * Where a theme with a card comes from, and what its record still has.
     *
     * @return array{source:?string, revision:?string, has_previous:bool, hidden_folder:?string,
     *     parts_warning?:string, block_conflicts?:list<string>}
     *         `source`:
     *         `pack`, `folder` or `installed`; `has_previous`: it can go back to another version;
     *         `hidden_folder`: the hand-copied folder of its name that is there and not used, from the site's own
     */
    public function about(string $name): array
    {
        try {
            $theme = $this->themes->resolve($name);
            $hasPrevious = $theme?->revision !== null && $this->themes->previous($name) !== null;
        } catch (ThemeConfigError) {
            $theme = null; // it went since the card was made
            $hasPrevious = false;
        }
        $warning = $theme === null ? null : $this->status?->partsWarning(
            $theme->dir,
            $name,
            $theme->source === 'installed' ? $theme->revision : null,
        );
        $conflicts = $this->blockConflicts($name);
        return [
            ...($warning === null ? [] : ['parts_warning' => $warning]),
            ...($conflicts === [] ? [] : ['block_conflicts' => $conflicts]),
            'source' => $theme?->source,
            'revision' => $theme?->revision,
            'has_previous' => $hasPrevious,
            'hidden_folder' => $theme?->source === 'installed'
                && $this->themes->hasFolder($name) ? "themes/{$name}/" : null,
        ];
    }

    /**
     * The live theme's blocks it cannot bring, from the last repair (spec: "the theme's card … name it").
     *
     * @return list<string>
     */
    private function blockConflicts(string $name): array
    {
        try {
            $last = $this->repairs === null ? null : ($this->repairs)()->last();
        } catch (\Throwable) {
            return [];
        }
        if ($last === null || strtolower($last->theme) !== strtolower($name)) {
            return [];
        }
        return array_map(
            static fn (array $c): string => "Its block “{$c['block']}” clashes with {$c['with']}. {$c['why']}",
            $last->conflicts,
        );
    }

    public function definition(string $name, string $path): ?BlockDefinition
    {
        if (!preg_match('~^blocks/([a-z][a-z0-9_-]*)\.twig$~D', $path, $match)) {
            return null;
        }
        $dir = $this->themes->resolve($name)?->dir;
        return $dir === null ? null : ($this->parts?->read($dir)->blocks[$match[1]] ?? null);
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
