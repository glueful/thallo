<?php

declare(strict_types=1);

namespace Thallo\Render;

use Thallo\Contracts\Delivery\PreviewThemeValidator;
use Thallo\Render\Themes\Check\ThemeLoadCheck;
use Thallo\Render\Themes\Store\ThemeResolver;

/**
 * The render pack's theme validation (preview-sessions spec §5) — the SAME ladder
 * semantics ThemeLocator resolves with: 'default' (the pack theme) is always valid;
 * anything else must be an app theme, as ThemeResolver finds it, that loads: nothing in its theme.json or
 * its stylesheets that would fail on the live site. Its templates are not looked at.
 */
final class RenderThemeValidator implements PreviewThemeValidator
{
    private readonly ThemeLoadCheck $load;
    private readonly ThemeResolver $themes;

    /**
     * @param bool $styles whether a problem in its stylesheets counts too: no when the page cache is
     *        off, because the site can then serve a theme that links its own CSS
     */
    public function __construct(
        string $appThemesDir,
        ?ThemeLoadCheck $load = null,
        private readonly bool $styles = true,
        ?ThemeResolver $themes = null,
    ) {
        $this->themes = $themes ?? new ThemeResolver($appThemesDir, dirname(__DIR__) . '/themes');
        $this->load = $load ?? new ThemeLoadCheck();
    }

    public function isValidTheme(string $name): bool
    {
        if ($name === 'default') {
            return true;
        }
        if (preg_match('/\A[a-z0-9][a-z0-9_-]*\z/i', $name) !== 1) {
            return false; // path-safe names only — this value ends up in filesystem paths
        }
        try {
            $theme = $this->themes->resolve($name);
        } catch (ThemeConfigError) {
            return false; // its record is broken; ActiveThemeSource and render:theme:check say how
        }
        return $theme !== null && $this->load->problems($theme->dir, $this->styles) === [];
    }
}
