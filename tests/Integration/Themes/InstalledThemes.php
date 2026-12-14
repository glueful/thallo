<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Themes;

use Glueful\Application;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Thallo\Core\Tests\Support\ThemeFixture;
use Thallo\Render\Themes\Store\ThemeRecord;
use Thallo\Render\Themes\Store\ThemeRecords;
use Thallo\Render\Themes\Store\ThemeResolver;

/** Themes with a record, in the app's own themes/.installed, removed after the test. */
trait InstalledThemes
{
    use ThemeFolders;

    /** @var list<string> */
    private array $installed = [];

    private function themesDir(): string
    {
        return $this->appContext()->getBasePath() . '/themes';
    }

    /**
     * Puts a whole version of a theme beside the others, as an install leaves it, and no record.
     *
     * @param array<string,string> $files path in the theme => contents
     * @param array<string,mixed> $json on top of a complete theme.json
     */
    private function version(string $name, array $files = [], array $json = []): string
    {
        $this->installed[] = strtolower($name);
        $version = ThemeRecord::newId();
        $path = '.installed/' . strtolower($name) . '/' . $version;
        foreach ($files as $file => $contents) {
            $this->put($path, $file, $contents);
        }
        ThemeFixture::write($this->themesDir() . '/' . $path, $name, $json);
        touch($this->themesDir() . '/' . $path . '.lease');
        return $version;
    }

    private function record(ThemeRecord $record): ThemeRecord
    {
        $this->installed[] = $record->name;
        (new ThemeRecords($this->themesDir()))->write($record);
        return $record;
    }

    /**
     * An installed theme under a name no other test has used.
     *
     * @param array<string,string> $files
     * @param array<string,mixed> $json
     */
    private function installed(array $files = [], array $json = []): ThemeRecord
    {
        $name = 'stored' . bin2hex(random_bytes(4));
        return $this->record(ThemeRecord::installed($name, $this->version($name, $files, $json)));
    }

    /** @param array<string,string> $files */
    private function replaced(ThemeRecord $record, array $files): ThemeRecord
    {
        return $this->record($record->replacedBy($this->version($record->name, $files)));
    }

    private function versionDir(ThemeRecord $record): string
    {
        return "{$this->themesDir()}/.installed/{$record->name}/{$record->current}";
    }

    /** What the next request would do first: it has a container, and so a resolver, of its own. */
    private function nextRequest(): void
    {
        $this->container()->get(ThemeResolver::class)->forget();
    }

    /** @param array<string,string> $cookies */
    private static function ask(Application $app, string $uri, array $cookies = []): Response
    {
        return $app->handle(Request::create($uri, 'GET', [], $cookies));
    }

    private function removeInstalledThemes(): void
    {
        $this->nextRequest();
        $base = $this->appContext()->getBasePath();
        foreach (array_unique($this->installed) as $name) {
            exec('rm -rf ' . escapeshellarg("{$base}/themes/.installed/{$name}") . ' '
                . escapeshellarg("{$base}/themes/.installed/{$name}.json") . ' '
                . escapeshellarg("{$base}/storage/cache/twig/{$name}") . '{,@*}');
        }
        @rmdir("{$base}/themes/.installed");
        $this->installed = [];
        $this->removeThemes();
        $this->nextRequest();
    }
}
