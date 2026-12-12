<?php

declare(strict_types=1);

namespace Thallo\Render;

use Thallo\Contracts\Delivery\PreviewThemeValidator;
use Thallo\Render\Themes\Check\ThemeLoadCheck;

/**
 * The render pack's theme validation (preview-sessions spec §5) — the SAME ladder
 * semantics ThemeLocator resolves with: 'default' (the pack theme) is always valid;
 * anything else must be an app themes/{name} directory that loads: nothing in its theme.json or
 * its stylesheets that would fail on the live site. Its templates are not looked at.
 */
final class RenderThemeValidator implements PreviewThemeValidator
{
    private readonly ThemeLoadCheck $load;

    /**
     * @param bool $styles whether a problem in its stylesheets counts too: no when the page cache is
     *        off, because the site can then serve a theme that links its own CSS
     */
    public function __construct(
        private readonly string $appThemesDir,
        ?ThemeLoadCheck $load = null,
        private readonly bool $styles = true,
    ) {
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
        $dir = rtrim($this->appThemesDir, '/') . '/' . $name;
        return is_dir($dir) && $this->load->problems($dir, $this->styles) === [];
    }
}
