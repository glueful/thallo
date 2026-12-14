<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeChanges;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Thallo\Contracts\Delivery\PreviewThemeValidator;
use Thallo\Core\Tests\Support\HandMadeZip;
use Thallo\Core\Tests\Support\ThemeFixture;
use Thallo\Core\Tests\Support\ThemeStoreFolder;
use Thallo\Render\ThemeLocator;
use Thallo\Render\Themes\Archive\ThemeArchiveReader;
use Thallo\Render\Themes\Archive\ThemeArchiveRefused;
use Thallo\Render\Themes\Store\ThemeFiles;
use Thallo\Render\Themes\Store\ThemeIncoming;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\Themes\ThemeGallery;
use Thallo\Render\Themes\ThemeUploads;

/** An uploaded theme waits for its owner's decision, seen by nobody else. */
final class ThemeUploadsTest extends TestCase
{
    use ThemeStoreFolder;

    public function testAnUploadIsUnpackedForWhoeverSentIt(): void
    {
        $uploads = $this->uploads();
        $id = $uploads->stage($this->zip(['templates/blocks/html.twig' => 'x', 'templates/a.twig' => 'a']), 'ada');

        self::assertMatchesRegularExpression('/\A[0-9a-f]{32}\z/', $id);
        $dir = (string) $uploads->dir($id, 'ada');
        self::assertSame('a', file_get_contents($dir . '/templates/a.twig'));
        self::assertFileExists($dir . '/theme.json');
        self::assertSame(['templates/blocks/html.twig'], $uploads->leftOut($id, 'ada'));
        self::assertFileDoesNotExist($dir . '/templates/blocks/html.twig');

        self::assertNull($uploads->dir($id, 'eve'));
        self::assertSame([], $uploads->leftOut($id, 'eve'));
        $uploads->discard($id, 'eve');
        self::assertSame($dir, $uploads->dir($id, 'ada'), 'nobody else can remove it');
        $uploads->discard($id, 'ada');
        self::assertNull($uploads->dir($id, 'ada'));
        self::assertSame([], $this->waiting());
        $uploads->discard($id, 'ada');
    }

    #[DataProvider('whatIsNoId')]
    public function testWhatIsNoIdIsNotLookedFor(string $id): void
    {
        $uploads = $this->uploads();
        $real = $uploads->stage($this->zip(), 'ada');
        // As an upload would be at the place such an id leads to.
        $about = (string) file_get_contents("{$this->themes}/" . self::incoming() . "/{$real}/upload.json");
        $this->file('themes/upload.json', $about);
        $this->file('themes/theme/theme.json', '{}');
        $this->file('themes/' . self::incoming() . '/upload.json', $about);
        $this->file('themes/' . self::incoming() . '/theme/theme.json', '{}');

        self::assertNull($uploads->dir($id, 'ada'));
        $uploads->discard($id, 'ada');
        self::assertFileExists("{$this->themes}/upload.json");
        self::assertNotNull($uploads->dir($real, 'ada'));
    }

    /** @return iterable<string, array{string}> */
    public static function whatIsNoId(): iterable
    {
        yield 'nothing' => [''];
        yield 'the folder itself' => ['.'];
        yield 'out of it' => ['..'];
        yield 'a path' => ['../' . self::incoming()];
        yield 'capitals' => [str_repeat('A', 32)];
        yield 'too short' => [str_repeat('a', 31)];
        yield 'a line break after it' => [str_repeat('a', 32) . "\n"];
        yield 'one nobody has' => [str_repeat('a', 32)];
    }

    public function testNobodyHasNoUploads(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->uploads()->stage($this->zip(), '');
    }

    public function testARefusedZipLeavesNothing(): void
    {
        $uploads = $this->uploads();
        $zip = $this->file('bad.zip', HandMadeZip::bytes([
            ['name' => 'theme.json', 'data' => ThemeFixture::json('a')],
            ['name' => 'templates/a.twig', 'data' => 'x', 'crc' => 1],
        ]));
        $this->assertRefused($uploads, $zip, 'damaged');
        $this->assertRefused($uploads, $this->file('no.zip', 'no zip'), 'not a zip');
        // It is read whole, and more than once.
        $large = json_encode(['name' => 'a', 'x' => str_repeat('x', 1024 * 1024)]);
        $this->assertRefused($uploads, $this->zip(['theme.json' => $large]), 'theme.json');
    }

    public function testADiskThatRefusesLeavesNoUpload(): void
    {
        $uploads = $this->uploads();
        $uploads->stage($this->zip(), 'ada');
        $before = $this->waiting();
        $this->forbid("{$this->themes}/" . self::incoming(), 0500, is_writable(...));
        try {
            $uploads->stage($this->zip(), 'ada');
            self::fail('It should not have been kept.');
        } catch (ThemeArchiveRefused) {
            self::fail('A disk fault is not the theme\'s.');
        } catch (\RuntimeException) {
        }
        self::assertSame($before, $this->waiting());
    }

    /** Killed while it unpacked: the files are there, and nothing says whose. */
    public function testOneThatWasNeverFinishedIsNoUpload(): void
    {
        $uploads = $this->uploads();
        $id = $uploads->stage($this->zip(), 'ada');
        $about = "{$this->themes}/" . self::incoming() . "/{$id}/upload.json";
        $json = (string) file_get_contents($about);
        foreach ([substr($json, 0, 20), '', '[]', 'null'] as $half) {
            file_put_contents($about, $half);
            self::assertNull($uploads->dir($id, 'ada'));
        }
        unlink($about);
        self::assertNull($uploads->dir($id, 'ada'));
        (new ThemeIncoming($this->themes))->sweep(time() + 3700);
        self::assertSame([], $this->waiting());
    }

    public function testItIsThereForAnHourByTheTimeStoredInIt(): void
    {
        $uploads = $this->uploads();
        $id = $uploads->stage($this->zip(), 'ada');
        $folder = "{$this->themes}/" . self::incoming() . "/{$id}";
        $about = json_decode((string) file_get_contents("{$folder}/upload.json"), true);
        $storedAt = static fn (int $when): int|false => file_put_contents(
            "{$folder}/upload.json",
            json_encode(['created' => $when] + $about),
        );
        $storedAt(time() - 3590);
        self::assertNotNull($uploads->dir($id, 'ada'));
        $storedAt(time() - 3600);
        touch($folder);
        self::assertNull($uploads->dir($id, 'ada'), 'touched, and as old as it was');
        $storedAt(time() + 7200);
        self::assertNull($uploads->dir($id, 'ada'), 'the clock was set back');
    }

    /** A thing that is in use may have any time on it: it is new to this disk. */
    public function testTheSweepDoesNotGoByATimeThatCanBeSet(): void
    {
        $uploads = $this->uploads();
        $id = $uploads->stage($this->zip(), 'ada');
        $incoming = new ThemeIncoming($this->themes);
        $copy = $incoming->path() . '/aaaaaaaaaaaaaaaa';
        ThemeFiles::copy((string) $uploads->dir($id, 'ada'), $copy);
        touch($copy, time() - 90000);
        touch($incoming->path() . "/{$id}", time() - 90000);
        $incoming->sweep();
        self::assertDirectoryExists($copy);
        self::assertNotNull($uploads->dir($id, 'ada'));

        $incoming->sweep(time() - 7200);
        self::assertDirectoryExists($copy, 'the clock was set back');
        $incoming->sweep(time() + 3700);
        self::assertSame([], $this->waiting());
    }

    public function testTheSweepRemovesOnlyWhatThalloPutThere(): void
    {
        $outside = $this->file('outside/upload.json', 'kept');
        $incoming = new ThemeIncoming($this->themes);
        self::open($incoming);
        $this->file('themes/' . self::incoming() . '/notes.txt');
        $this->file('themes/' . self::incoming() . '/backup/theme.json');
        $this->file('themes/' . self::incoming() . '/reviews/notes.json');
        $this->file('themes/' . self::incoming() . '/reviews/' . str_repeat('b', 32) . '.json');
        symlink(dirname($outside), $incoming->path() . '/' . str_repeat('c', 32));
        $incoming->sweep(time() + 3700);

        self::assertSame(['backup', 'notes.txt'], $this->waiting());
        self::assertSame(['notes.json'], self::entries($incoming->reviews()));
        self::assertSame('kept', file_get_contents($outside), 'a link goes, and what it leads to stays');
    }

    /** Each can be 50 MB, so a user who only uploads would fill the disk. */
    public function testOneUserHasFiveAtMostAndTheOldestGoes(): void
    {
        $uploads = $this->uploads();
        $zip = $this->zip();
        $others = $uploads->stage($zip, 'eve');
        $ids = [];
        for ($i = 0; $i < 7; $i++) {
            $ids[] = $id = $uploads->stage($zip, 'ada');
            // A second apart.
            $file = "{$this->themes}/" . self::incoming() . "/{$id}/upload.json";
            $about = json_decode((string) file_get_contents($file), true);
            file_put_contents($file, json_encode(['created' => time() - 100 + $i] + $about));
        }
        $there = array_filter($ids, static fn (string $id): bool => $uploads->dir($id, 'ada') !== null);
        self::assertSame(array_slice($ids, 2), array_values($there));
        self::assertCount(6, $this->waiting());
        self::assertNotNull($uploads->dir($others, 'eve'));
    }

    public function testNobodyElseOnTheServerCanLookInside(): void
    {
        $umask = umask(0);
        try {
            $id = $this->uploads()->stage($this->zip(), 'ada');
        } finally {
            umask($umask);
        }
        $incoming = "{$this->themes}/" . self::incoming();
        foreach ([$incoming, "{$incoming}/reviews", "{$incoming}/{$id}", "{$incoming}/{$id}/theme"] as $dir) {
            self::assertSame(0700, fileperms($dir) & 0777, $dir);
        }
        foreach (['upload.json', 'theme/theme.json'] as $file) {
            self::assertSame(0600, fileperms("{$incoming}/{$id}/{$file}") & 0777, $file);
        }
    }

    /** Whoever can put a link there would decide what was uploaded. */
    public function testNothingIsFoundThroughALink(): void
    {
        $uploads = $this->uploads();
        $id = $uploads->stage($this->zip(), 'ada');
        self::assertNotNull($uploads->dir($id, 'ada'));
        rename("{$this->themes}/" . self::incoming(), $this->base . '/elsewhere');
        symlink($this->base . '/elsewhere', "{$this->themes}/" . self::incoming());
        self::assertNull($uploads->dir($id, 'ada'));
    }

    /** By its name, a path, another spelling or a link: no service of the site takes it for a theme. */
    public function testNoThemeServiceOpensAnUpload(): void
    {
        $uploads = $this->uploads();
        $id = $uploads->stage($this->zip(['templates/index.twig' => 'mine']), 'ada');
        symlink(self::incoming() . "/{$id}/theme", "{$this->themes}/sly");
        symlink(self::incoming(), "{$this->themes}/shelf");
        $pack = dirname(__DIR__, 3) . '/packages/thallo-render/themes';
        $themes = new ThemeResolver($this->themes, $pack);
        $all = new class implements PreviewThemeValidator {
            public function isValidTheme(string $name): bool
            {
                return true;
            }
        };
        $gallery = new ThemeGallery($this->themes, $pack, $all, $themes);
        $in = self::incoming();

        self::assertSame(['default'], $themes->names());
        self::assertCount(1, $gallery->cards());
        foreach (
            [
                "{$in}/{$id}/theme", "./{$in}/{$id}/theme", "../themes/{$in}/{$id}/theme",
                strtoupper($in) . "/{$id}/theme", 'sly', "shelf/{$id}/theme", $in,
                "{$this->themes}/{$in}/{$id}/theme",
            ] as $name
        ) {
            self::assertNull($themes->resolve($name), $name);
            self::assertNull($gallery->card($name), $name);
            $active = (new ThemeLocator($name, $this->themes, $pack, [], $themes))->activePaths();
            self::assertSame('default', $active['name'], $name);
        }
    }

    public function testWithNoUploadThereIsNoFolder(): void
    {
        $uploads = $this->uploads();
        self::assertNull($uploads->dir(str_repeat('a', 32), 'ada'));
        $uploads->discard(str_repeat('a', 32), 'ada');
        (new ThemeIncoming($this->themes))->sweep();
        self::assertSame([], self::entries($this->themes));
    }

    private function assertRefused(ThemeUploads $uploads, string $zip, string $why): void
    {
        try {
            $uploads->stage($zip, 'ada');
            self::fail("It should be refused: {$why}");
        } catch (ThemeArchiveRefused $e) {
            self::assertStringContainsString($why, $e->getMessage());
        }
        self::assertSame([], $this->waiting());
    }

    private function uploads(): ThemeUploads
    {
        return new ThemeUploads(
            new ThemeIncoming($this->themes),
            new ThemeArchiveReader(20 * 1024 * 1024, 50 * 1024 * 1024, 2000),
        );
    }

    /** @param array<string, string> $files on top of a theme.json */
    private function zip(array $files = []): string
    {
        $file = $this->base . '/theme' . bin2hex(random_bytes(4)) . '.zip';
        $zip = new \ZipArchive();
        $zip->open($file, \ZipArchive::CREATE);
        foreach ($files + ['theme.json' => ThemeFixture::json('aurora')] as $path => $contents) {
            $zip->addFromString($path, $contents);
        }
        $zip->close();
        return $file;
    }

    /** @return list<string> */
    private function waiting(): array
    {
        return array_values(array_diff(self::entries("{$this->themes}/" . self::incoming()), ['reviews']));
    }

    /** @return list<string> */
    private static function entries(string $dir): array
    {
        clearstatcache();
        return is_dir($dir) ? array_values(array_diff(scandir($dir) ?: [], ['.', '..'])) : [];
    }
}
