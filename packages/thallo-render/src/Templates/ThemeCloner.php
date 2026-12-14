<?php

declare(strict_types=1);

namespace Thallo\Render\Templates;

use Thallo\Contracts\Delivery\PreviewThemeValidator;
use Thallo\Render\ThemeConfigError;
use Thallo\Render\Themes\Check\ThemeLoadCheck;
use Thallo\Render\Themes\Store\ThemeCopy;
use Thallo\Render\Themes\Store\ThemeIncoming;
use Thallo\Render\Themes\Store\ThemeResolver;

/**
 * Makes a new theme in themes/ by copying one, by the rules that the folders themselves show, for code that
 * builds one by hand. The site never does: there a copy is reviewed and confirmed
 * ({@see \Thallo\Render\Themes\ThemeReviews}, {@see \Thallo\Render\Themes\ThemeChanges}), since a name may
 * be in use where no folder shows it.
 *
 *   - new name grammar: lowercase [a-z0-9][a-z0-9_-]* and never 'default'
 *     (path-safe by construction — the name becomes a filesystem directory
 *     and later a URL query value);
 *   - theme.json's "name" is rewritten to the new theme name, and its gallery card reset
 *     ({@see \Thallo\Render\Themes\Store\ThemeManifest::copied()}).
 *
 * Trust tier: templates.manage — the same operator surface as template
 * editing (the caller gates; this class only enforces the file rules).
 */
final class ThemeCloner
{
    private readonly ThemeResolver $themes;

    public function __construct(
        private readonly string $appThemesDir,
        private readonly string $packThemesDir,
        private readonly PreviewThemeValidator $validator,
        ?ThemeResolver $themes = null,
    ) {
        $this->themes = $themes ?? new ThemeResolver($appThemesDir, $packThemesDir);
    }

    /**
     * @return array{name:string,path:string}
     * @throws \InvalidArgumentException|\RuntimeException with a message for whoever asks
     */
    public function clone(string $newName, string $from = 'default'): array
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
