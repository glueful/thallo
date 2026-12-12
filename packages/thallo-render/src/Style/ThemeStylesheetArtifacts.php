<?php

declare(strict_types=1);

namespace Thallo\Render\Style;

use Psr\Log\LoggerInterface;
use Thallo\Render\Contribution\RenderContributionRegistry;
use Thallo\Render\ThemeLocator;

/**
 * Builds and stores the layered theme artifact per theme (visual builder spec §2.2, §2.4):
 * memoised per process, written under storage/cache/style so the served file is a cheap read,
 * and rebuilt whenever the content hash changes. One built while a stylesheet could not be read
 * serves the page that links it, and is built again once the file can be read.
 */
final class ThemeStylesheetArtifacts
{
    /** @var array<string, ThemeStylesheetArtifact> theme name => artifact */
    private array $memo = [];

    public function __construct(
        private readonly string $cacheDir,
        private readonly ?RenderContributionRegistry $contributions = null,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public function forTheme(ThemeLocator $theme): ThemeStylesheetArtifact
    {
        $name = $theme->activePaths()['name'];
        $built = $this->memo[$name] ?? null;
        if ($built !== null && !self::canReadMore($built)) {
            return $built;
        }
        $dir = $theme->themeDir();
        $files = array_map(static fn (string $rel): string => $dir . '/' . $rel, $theme->vocabulary()->stylesheets());
        $artifact = ThemeStylesheetArtifact::build($files, $this->contributions?->frozenStylesheets() ?? []);
        foreach ($artifact->unreadable as $file) {
            $this->logger?->warning(
                "[Thallo] The stylesheet {$file} cannot be read, so the site is served without it."
                    . ' Let the web server read the file.',
            );
        }
        $this->write($artifact);
        return $this->memo[$name] = $artifact;
    }

    /** Whether a stylesheet this was built without can be read by now. */
    private static function canReadMore(ThemeStylesheetArtifact $built): bool
    {
        foreach ($built->unreadable as $file) {
            clearstatcache(true, $file);
            if (is_readable($file)) {
                return true;
            }
        }
        return false;
    }

    /** The stored CSS for a hash, or null when no such artifact was built or it cannot be read. */
    public function read(string $hash): ?string
    {
        $file = $this->cacheDir . '/' . ThemeStylesheetArtifact::fileName($hash);
        foreach ($this->memo as $artifact) {
            if ($artifact->hash === $hash) {
                return $artifact->css;
            }
        }
        $css = is_file($file) ? @file_get_contents($file) : false;
        return $css === false ? null : $css;
    }

    private function write(ThemeStylesheetArtifact $artifact): void
    {
        $file = $this->cacheDir . '/' . ThemeStylesheetArtifact::fileName($artifact->hash);
        if (is_file($file)) {
            return;
        }
        if (!is_dir($this->cacheDir)) {
            @mkdir($this->cacheDir, 0755, true);
        }
        @file_put_contents($file, $artifact->css);
    }
}
