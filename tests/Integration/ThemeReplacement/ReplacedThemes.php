<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeReplacement;

use Thallo\Core\Tests\Integration\ThemeChanges\ReviewedThemes;
use Thallo\Core\Tests\Support\HeldThemeLock;
use Thallo\Render\Themes\Store\ResolvedTheme;
use Thallo\Render\Themes\Store\ThemeCleanup;
use Thallo\Render\Themes\Store\ThemeIncoming;
use Thallo\Render\Themes\Store\ThemeRecord;
use Thallo\Render\Themes\Store\ThemeRecords;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\Themes\ThemeReview;

/** Themes that are replaced and put back with the services the site has, each version with words of its own. */
trait ReplacedThemes
{
    use ReviewedThemes;

    /**
     * Of a theme that says this on its home page.
     *
     * @param array<string,string> $files
     */
    private function replaceReview(string $name, string $says, array $files = []): ThemeReview
    {
        $upload = $this->upload($files + ['templates/index.twig' => $says]);
        return $this->services()->reviews()->replace($upload, self::ADA, $name);
    }

    /** @param array<string,string> $files */
    private function replaceWith(string $name, string $says, array $files = [], bool $live = true): ResolvedTheme
    {
        $review = $this->replaceReview($name, $says, $files);
        return $this->services()->changes()->replace($review->token, self::ADA, $live);
    }

    private function putBack(string $name, bool $live = true): ResolvedTheme
    {
        $review = $this->services()->reviews()->restore($name, self::ADA);
        return $this->services()->changes()->restore($review->token, self::ADA, $live);
    }

    /** @param array<string,string> $files */
    private function installNamed(string $says, array $files = []): ResolvedTheme
    {
        $upload = $this->upload($files + ['templates/index.twig' => $says]);
        $review = $this->services()->reviews()->install($upload, self::ADA, $this->free());
        return $this->services()->changes()->install($review->token, self::ADA, false);
    }

    /**
     * A folder that somebody copied to themes/.
     *
     * @param array<string,string> $files
     */
    private function copiedByHand(string $says, array $files = []): string
    {
        $name = $this->theme($files + ['templates/index.twig' => $says]);
        $this->installed[] = $name;
        return $name;
    }

    private function recordOf(string $name): ?ThemeRecord
    {
        return (new ThemeRecords($this->themesDir()))->read($name);
    }

    /** What the next request has of it. */
    private function now(string $name): ?ResolvedTheme
    {
        $this->nextRequest();
        return $this->container()->get(ThemeResolver::class)->resolve($name);
    }

    private function homeOf(string $name): string
    {
        return (string) @file_get_contents($this->now($name)?->dir . '/templates/index.twig');
    }

    /** As the next theme change does first. The lock is taken to be held. */
    private function cleanUpLater(int $seconds = 3700): void
    {
        $this->nextRequest();
        $twig = $this->appContext()->getBasePath() . '/storage/cache/twig';
        $incoming = $this->container()->get(ThemeIncoming::class);
        (new ThemeCleanup($this->themesDir(), $twig, $incoming, new HeldThemeLock()))->run(time() + $seconds);
    }

    /** @return list<string> the ids of the versions that are on the disk */
    private function versionsOnDisk(string $name): array
    {
        return array_map(
            static fn (string $dir): string => basename($dir),
            glob("{$this->themesDir()}/.installed/{$name}/*", GLOB_ONLYDIR) ?: [],
        );
    }
}
