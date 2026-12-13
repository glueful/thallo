<?php

declare(strict_types=1);

namespace Thallo\Render\Templates;

use Thallo\Contracts\Delivery\PreviewThemeValidator;
use Thallo\Render\ThemeConfigError;
use Thallo\Render\Themes\Check\ThemeLoadCheck;
use Thallo\Render\Themes\Store\ThemeCopy;
use Thallo\Render\Themes\Store\ThemeIncoming;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\Themes\ThemeChangeRefused;
use Thallo\Render\Themes\ThemeChanges;
use Thallo\Render\Themes\ThemeReviews;

/**
 * Makes a new theme in themes/ by copying one, in one call: the review of it ({@see ThemeReviews}) and
 * its confirmation ({@see ThemeChanges}), for whoever does not show the review to anybody first. So it
 * never makes a theme live: a name that is in use is refused, and so is one that is taken.
 *
 *   - new name grammar: lowercase [a-z0-9][a-z0-9_-]* and never 'default'
 *     (path-safe by construction — the name becomes a filesystem directory
 *     and later a URL query value);
 *   - theme.json's "name" is rewritten to the new theme name, and its gallery card reset
 *     ({@see \Thallo\Render\Themes\Store\ThemeManifest::copied()}).
 *
 * Built without the two, it knows only the folders, and copies by the rules it can see there.
 *
 * Trust tier: templates.manage — the same operator surface as template
 * editing (the caller gates; this class only enforces the file rules).
 */
final class ThemeCloner
{
    private readonly ThemeResolver $themes;

    /**
     * @param ?\Closure(): ThemeReviews $reviews built when it is asked for: the console builds every command
     * @param ?\Closure(): ThemeChanges $changes the same
     */
    public function __construct(
        private readonly string $appThemesDir,
        private readonly string $packThemesDir,
        private readonly PreviewThemeValidator $validator,
        ?ThemeResolver $themes = null,
        private readonly ?\Closure $reviews = null,
        private readonly ?\Closure $changes = null,
    ) {
        $this->themes = $themes ?? new ThemeResolver($appThemesDir, $packThemesDir);
    }

    /**
     * @param string $user the uuid of whoever asks, or who it is in its place
     * @return array{name:string,path:string}
     * @throws \InvalidArgumentException|\RuntimeException with a message for whoever asks
     */
    public function clone(string $newName, string $from = 'default', string $user = ThemeChanges::TERMINAL): array
    {
        if (preg_match('/\A[a-z0-9][a-z0-9_-]*\z/', $newName) !== 1) {
            throw new \InvalidArgumentException(
                'Theme name must be lowercase letters/digits with dashes or underscores.',
            );
        }
        if ($newName === 'default') {
            throw new \InvalidArgumentException("'default' is the pack theme — pick another name.");
        }

        $source = $this->sourceDir($from);
        $themesDir = rtrim($this->appThemesDir, '/');
        $dest = $themesDir . '/' . $newName;
        if (is_dir($dest)) {
            throw new \RuntimeException("Theme '{$newName}' already exists.");
        }
        if ($this->reviews !== null && $this->changes !== null) {
            return $this->reviewAndConfirm($newName, $from, $user);
        }
        if ($this->themes->hasRecord($newName)) {
            throw new \RuntimeException($this->themes->resolve($newName) !== null
                ? "Theme '{$newName}' already exists."
                : "Theme '{$newName}' was deleted and is still being cleared away — pick another name.");
        }
        if (!is_dir($themesDir) && !@mkdir($themesDir, 0755, true)) {
            throw new \RuntimeException("Cannot create the themes directory ({$themesDir}) — is the app dir writable?");
        }
        if (!is_writable($themesDir)) {
            throw new \RuntimeException("The themes directory ({$themesDir}) is not writable by the server.");
        }

        $incoming = new ThemeIncoming($themesDir);
        $copy = ThemeCopy::ofTheme($incoming, $source, $from, $newName);
        try {
            $copy->moveTo($dest);
        } finally {
            $copy->remove();
            $incoming->tidy();
        }
        return ['name' => $newName, 'path' => $dest];
    }

    /** @return array{name:string,path:string} */
    private function reviewAndConfirm(string $name, string $from, string $user): array
    {
        try {
            $review = ($this->reviews)()->duplicate($from, $user, $name);
        } catch (\RuntimeException $e) {
            // A disk's fault names a place on the server, which the owner has no use for.
            throw $e::class === \RuntimeException::class
                ? ThemeChangeRefused::unwritable($this->appThemesDir, $e, $user === ThemeChanges::TERMINAL)
                : $e;
        }
        try {
            $theme = ($this->changes)()->duplicate($review->token, $user, false);
        } catch (\Throwable $e) {
            ($this->reviews)()->used($review); // nobody else has its token
            throw $e;
        }
        return ['name' => $theme->name, 'path' => $theme->dir];
    }

    private function sourceDir(string $from): string
    {
        if ($from === 'default') {
            return $this->packThemesDir . '/default';
        }
        $isName = preg_match('/\A[a-z0-9][a-z0-9_-]*\z/i', $from) === 1;
        $broken = false;
        try {
            $dir = $isName ? $this->themes->resolve($from)?->dir : null;
        } catch (ThemeConfigError) {
            $dir = null;
            $broken = true;
        }
        $valid = $this->validator->isValidTheme($from);
        // A stylesheet it cannot read it cannot copy either.
        if ($dir === null || !$valid || ThemeLoadCheck::unreadable($dir) !== []) {
            if ($dir !== null || $broken) {
                throw new \InvalidArgumentException(
                    "Theme '{$from}' has problems, so it cannot be copied. "
                        . "To see them: php glueful render:theme:check {$from}",
                );
            }
            throw new \InvalidArgumentException("Unknown source theme '{$from}'.");
        }
        return $dir;
    }
}
