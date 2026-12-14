<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeDeletion;

use Thallo\Contracts\Themes\ThemeChangeLock;
use Thallo\Core\Tests\Integration\ThemeReplacement\ReplacedThemes;
use Thallo\Render\Themes\ThemeGallery;
use Thallo\Render\Themes\ThemeReview;

/** Themes that a test makes in the app's own themes/ and then deletes. */
trait DeletedThemes
{
    use ReplacedThemes;

    private function deleteReview(string $name, string $renderTheme = 'default'): ThemeReview
    {
        return $this->services($renderTheme)->reviews()->delete($name, self::ADA);
    }

    private function delete(string $name): void
    {
        $this->services()->changes()->delete($this->deleteReview($name)->token, self::ADA);
    }

    /** As the next change of any theme does first, with the lock. */
    private function nextOperation(): void
    {
        $lock = $this->container()->get(ThemeChangeLock::class);
        $lock->exclusive(fn () => $this->services()->cleanup($lock)->run());
    }

    private function isShown(string $name): bool
    {
        $this->nextRequest();
        foreach ($this->container()->get(ThemeGallery::class)->cards() as $card) {
            if (strtolower((string) $card->toArray()['name']) === strtolower($name)) {
                return true;
            }
        }
        return false;
    }

    /** For every visitor and in the admin; its files may still be there. */
    private function assertGoneForEverybody(string $name): void
    {
        self::assertNull($this->now($name));
        self::assertFalse($this->isShown($name));
        self::assertSame('default', $this->services()->usage()->inEffect($name));
    }

    private function assertNothingLeft(string $name): void
    {
        $this->assertGoneForEverybody($name);
        $themes = $this->themesDir();
        self::assertFalse(@lstat("{$themes}/{$name}"));
        self::assertFileDoesNotExist("{$themes}/.installed/{$name}.json");
        self::assertDirectoryDoesNotExist("{$themes}/.installed/{$name}");
        self::assertSame([], $this->takenAway());
    }

    /** @return list<string> */
    private function takenAway(): array
    {
        return glob("{$this->themesDir()}/.incoming-*-deleted-*") ?: [];
    }

    /** @return array<string,string> every file and link in it => what it has */
    private static function allOf(string $dir): array
    {
        $files = [];
        $all = new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS);
        foreach (new \RecursiveIteratorIterator($all) as $path => $file) {
            $path = (string) $path;
            $files[substr($path, strlen($dir))] = is_link($path)
                ? 'link ' . readlink($path)
                : (string) file_get_contents($path);
        }
        ksort($files);
        self::assertNotSame([], $files);
        return $files;
    }

    /** @return array<string,bool> path => whether the edit is switched on */
    private function editsOf(string $theme): array
    {
        $rows = $this->connection()->getPDO()->prepare('SELECT path, active FROM render_templates WHERE theme = ?');
        $rows->execute([$theme]);
        return array_map(boolval(...), $rows->fetchAll(\PDO::FETCH_KEY_PAIR));
    }
}
