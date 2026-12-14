<?php

declare(strict_types=1);

namespace Thallo\Render;

use Thallo\Contracts\Delivery\PreviewThemeValidator;
use Thallo\Contracts\Settings\RefreshableThemeSettingProvider;
use Thallo\Contracts\Settings\ThemeSettingProvider;
use Thallo\Render\Themes\Store\ThemeResolver;
use Psr\Log\LoggerInterface;

/**
 * The effective live theme (theme-setting spec §2): stored override →
 * RENDER_THEME env → 'default', memoized per unit of work: a request, or a
 * job in a worker ({@see ThemeResolver::unit()}), where the choice is read anew.
 * The override is REVALIDATED on every resolution — a row whose theme directory
 * was deleted or whose theme.json broke since the save logs and falls back; a
 * stale row can never reach ThemeLocator's throwing path.
 * The env ladder itself is untouched: ThemeLocator still silently falls back
 * on a MISSING env theme dir and still throws ThemeConfigError on a PRESENT
 * env dir with broken theme.json.
 */
final class ActiveThemeSource
{
    private ?string $memo = null;
    private int $unit = 0;

    public function __construct(
        /** Soft-bound (spec §2): null = no settings engine, env/config only. */
        private readonly ?ThemeSettingProvider $settings,
        private readonly PreviewThemeValidator $validator,
        private readonly string $envTheme,
        private readonly ?LoggerInterface $logger = null,
        private readonly ?ThemeResolver $themes = null,
    ) {
    }

    public function name(): string
    {
        $this->startUnit();
        return $this->memo ??= $this->resolve();
    }

    /** The theme of whichever workspace is in context at this call, and remembered by nobody. */
    public function nameNow(): string
    {
        $this->startUnit();
        return $this->resolve();
    }

    /** The settings are read anew once in each unit of work. */
    private function startUnit(): void
    {
        $unit = $this->themes?->unit() ?? 0;
        if ($unit === $this->unit) {
            return;
        }
        $this->memo = null;
        $this->unit = $unit;
        if ($this->settings instanceof RefreshableThemeSettingProvider) {
            $this->settings->refresh();
        }
    }

    private function resolve(): string
    {
        $override = $this->settings?->themeOverride();
        if ($override !== null && $override !== '') {
            if ($this->validator->isValidTheme($override)) {
                return $override;
            }
            $this->logger?->warning(
                "[Thallo] Stored theme '{$override}' is no longer valid; falling back to '{$this->envTheme}'."
                    . " To see why: php glueful render:theme:check {$override}"
                    . $this->recordError($override),
            );
        }
        return $this->envTheme;
    }

    /** What is wrong with the theme's record: the one fault that is not in the theme's own files. */
    private function recordError(string $name): string
    {
        try {
            $this->themes?->resolve($name);
            return '';
        } catch (ThemeConfigError $e) {
            return ' ' . $e->getMessage();
        }
    }
}
