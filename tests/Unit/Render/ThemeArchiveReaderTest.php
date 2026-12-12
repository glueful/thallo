<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Thallo\Core\Tests\Support\HandMadeZip;
use Thallo\Render\Templates\TemplatePolicy;
use Thallo\Render\Themes\Archive\ThemeArchiveReader;
use Thallo\Render\Themes\Archive\ThemeArchiveRefused;
use Thallo\Render\Themes\Archive\ThemeArchiveRules;

/** An uploaded theme: what is taken out of the zip, and what refuses it. */
final class ThemeArchiveReaderTest extends TestCase
{
    private const NOT_A_THEME = 'This is not a Thallo theme: it has no theme.json.';

    private string $base;
    private string $into;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/thallo-theme-zip-' . bin2hex(random_bytes(4));
        $this->into = $this->base . '/a/b/into';
        mkdir($this->into, 0755, true);
    }

    protected function tearDown(): void
    {
        exec('chmod -R u+rwX ' . escapeshellarg($this->base) . ' && rm -rf ' . escapeshellarg($this->base));
    }

    /** @return iterable<string, array{list<array<string, mixed>>, string}> entries, and words of the message */
    public static function hostile(): iterable
    {
        $named = static fn (string $name): array => [['name' => $name]];
        yield 'climbing' => [$named('../../evil.twig'), '"../../evil.twig" leads out'];
        yield 'climbing from inside' => [$named('templates/../../evil.twig'), '"templates/../../evil.twig" leads out'];
        yield 'climbing with a space' => [$named('templates/.. /evil.twig'), '"templates/.. /evil.twig"'];
        yield 'climbing out of __MACOSX' => [$named('__MACOSX/../../evil.twig'), '"__MACOSX/../../evil.twig" leads'];
        yield 'climbing as a hidden file' => [$named('../.evil'), '"../.evil" leads out'];
        yield 'a climbing folder' => [$named('../evil/'), '"../evil/" leads out'];
        yield 'absolute' => [$named('/tmp/evil.twig'), '"/tmp/evil.twig" leads out'];
        yield 'drive letter' => [$named('C:/evil.twig'), '"C:/evil.twig" leads out'];
        yield 'drive letter and no slash' => [$named('c:evil.twig'), '"c:evil.twig" leads out'];
        yield 'another computer' => [$named('\\\\host\\evil.twig'), '"//host/evil.twig" leads out'];
        yield 'backslash-climbing' => [$named('templates\\..\\..\\evil.twig'), '"templates/../../evil.twig" leads out'];
        yield 'an empty part' => [$named('templates//a.twig'), '"templates//a.twig"'];
        yield 'a dot part' => [$named('templates/./a.twig'), '"templates/./a.twig"'];
        yield 'no name' => [$named(''), '""'];

        $link = ['data' => '/etc/passwd', 'mode' => HandMadeZip::LINK];
        yield 'symlink' => [[['name' => 'assets/a.css'] + $link], '"assets/a.css" is a link'];
        yield 'symlink from another system' => [
            [['name' => 'assets/a.css', 'system' => 0] + $link],
            '"assets/a.css" is a link',
        ];
        yield 'symlink to a folder' => [[['name' => 'assets/a/'] + $link], '"assets/a/" is a link'];
        yield 'hidden symlink' => [[['name' => 'assets/.a'] + $link], '"assets/.a" is a link'];
        foreach (['device' => 0020666, 'disk' => 0060666, 'pipe' => 0010644, 'socket' => 0140755] as $kind => $mode) {
            yield $kind => [[['name' => 'assets/a.css', 'mode' => $mode]], '"assets/a.css" is neither a file'];
        }

        yield 'encrypted' => [[['name' => 'assets/a.css', 'flags' => 1]], '"assets/a.css" is protected'];
        yield 'another compression' => [
            [['name' => 'assets/a.css', 'method' => 12, 'stored' => 'BZh9']],
            '"assets/a.css" is compressed',
        ];

        $two = static fn (string $a, string $b): array => [['name' => $a], ['name' => $b]];
        yield 'case twins' => [$two('assets/a.css', 'assets/A.css'), '"assets/a.css" and "assets/A.css"'];
        yield 'case twins in folders' => [$two('assets/i/a.png', 'assets/I/b.png'), '"assets/i" and "assets/I"'];
        yield 'one name twice' => [$two('assets/a.css', 'assets/a.css'), '"assets/a.css" is in the zip twice'];
        yield 'twice, once by backslash' => [$two('templates/a.twig', 'templates\\a.twig'), '"templates/a.twig" is in'];
        yield 'a file, then a folder' => [$two('assets/a.css', 'assets/a.css/b.css'), '"assets/a.css" is both'];
        yield 'a folder, then a file' => [$two('assets/a.css/b.css', 'assets/a.css'), '"assets/a.css" is both'];

        yield 'a space' => [$named('assets/my photo.png'), '"assets/my photo.png" has a character'];
        yield 'a space at the end' => [$named('templates/a.twig '), '"templates/a.twig " has a character'];
        yield 'an accent' => [$named("assets/caf\u{e9}.png"), "\"assets/caf\u{e9}.png\" has a character"];
        yield 'the same accent in two parts' => [$named("assets/cafe\u{301}.png"), 'has a character'];
        yield 'not UTF-8' => [$named("assets/caf\xe9.png"), '"assets/caf?.png" has a character'];
        yield 'NUL' => [$named("assets/a.css\0.php"), 'has a character'];
        yield 'control and direction characters' => [
            $named("assets/a\e[31m\n\u{202e}gnp.css"),
            '"assets/a?[31m??gnp.css" has a character',
        ];
        yield 'a long name' => [
            $named('assets/' . str_repeat('a', 300) . 'end.css'),
            'aaaend.css" has a path that is too long',
        ];
        yield 'a deep path' => [$named('assets/' . str_repeat('a/', 40) . 'a.css'), 'too long or has too many folders'];

        foreach (['x.php', 'x.PHP', 'x.phtml', 'x.phar', 'x.php8', 'x.php.css', 'x.pHp5.txt', 'x.pht'] as $php) {
            yield $php => [$named("assets/{$php}"), "\"assets/{$php}\" is a PHP file"];
        }
        yield 'PHP at the root' => [$named('functions.php'), '"functions.php" is a PHP file'];
        yield 'PHP among the templates' => [$named('templates/x.php'), '"templates/x.php" is a PHP file'];
        yield 'PHP named as a template' => [$named('templates/x.php.twig'), '"templates/x.php.twig" is a PHP file'];
        yield 'PHP named as a licence' => [$named('LICENSE.php'), '"LICENSE.php" is a PHP file'];

        yield 'a program' => [$named('assets/run.sh'), '"assets/run.sh" is not a kind of file'];
        yield 'no extension' => [$named('assets/run'), '"assets/run" is not a kind of file'];
        yield 'HTML' => [$named('assets/page.html'), '"assets/page.html" is not a kind of file'];
        yield 'a template outside its folder' => [$named('page.twig'), '"page.twig" is not part of a theme'];
        yield 'a folder in capitals' => [$named('Templates/a.twig'), '"Templates/a.twig" is not part of a theme'];
        yield 'another folder' => [$named('src/site.css'), '"src/site.css" is not part of a theme'];
        yield 'text in another folder' => [$named('src/notes.txt'), '"src/notes.txt" is not part of a theme'];
        yield 'a font at the root' => [$named('a.woff2'), '"a.woff2" is not part of a theme'];

        $lie = ['name' => 'assets/a.css', 'data' => str_repeat('a', 300_000)];
        yield 'a lying size' => [[$lie + ['size' => 10]], '"assets/a.css"'];
        yield 'a lying size, stored' => [[$lie + ['size' => 10, 'method' => 0]], '"assets/a.css"'];
        yield 'too much at once' => [[$lie], 'too large'];
        yield 'less than it says' => [[['name' => 'assets/a.css', 'size' => 50]], '"assets/a.css" is damaged'];
        yield 'more than it says' => [
            [['name' => 'assets/a.css', 'data' => str_repeat('a', 500), 'size' => 50]],
            '"assets/a.css" is damaged',
        ];
        yield 'another checksum' => [[['name' => 'assets/a.css', 'crc' => 7]], '"assets/a.css" is damaged'];
        yield 'broken compression' => [
            [['name' => 'assets/a.css', 'data' => 'abc', 'stored' => "\xff\xff\xff"]],
            '"assets/a.css" is damaged',
        ];
    }

    /** @param list<array<string, mixed>> $entries */
    #[DataProvider('hostile')]
    public function testAHostileZipIsRefusedAndLeavesNothing(array $entries, string $says): void
    {
        // A good file first, so that a refusal while writing has something to take away.
        $message = $this->refusalOf(HandMadeZip::bytes([
            ['name' => 'theme.json', 'data' => '{}'],
            ['name' => 'assets/0.css'],
            ...$entries,
        ]));
        self::assertStringContainsString($says, $message);
        self::assertSame(1, preg_match('//u', $message));
        self::assertLessThan(400, strlen($message));

        $inFolder = [['name' => 'My theme/theme.json', 'data' => '{}']];
        foreach ($entries as $entry) {
            $inFolder[] = ['name' => 'My theme/' . ($entry['name'] === '' ? '/' : $entry['name'])] + $entry;
        }
        self::assertNotSame(self::NOT_A_THEME, $this->refusalOf(HandMadeZip::bytes($inFolder)));
    }

    public function testEveryNameIsCheckedBeforeAnythingIsWritten(): void
    {
        $damaged = ['name' => 'assets/a.css', 'crc' => 7];
        $message = $this->refusalOf(HandMadeZip::bytes([['name' => 'theme.json'], $damaged, ['name' => '../b']]));
        self::assertStringContainsString('"../b" leads out', $message);
    }

    public function testTooManyFilesAreRefused(): void
    {
        $entries = [['name' => 'theme.json']];
        for ($i = 0; $i < 20; $i++) {
            $entries[] = ['name' => "assets/{$i}.css", 'data' => ''];
        }
        self::assertStringContainsString('more than 20 files', $this->refusalOf(HandMadeZip::bytes($entries)));

        // Neither folders nor what is passed over count: a zip from Finder has a hidden twin of every file.
        array_pop($entries);
        foreach ($entries as $entry) {
            $entries[] = ['name' => '__MACOSX/._' . $entry['name']];
            $entries[] = ['name' => 'assets/' . count($entries) . '/', 'data' => ''];
        }
        $this->extract(HandMadeZip::bytes($entries));
        self::assertCount(20, $this->written());
    }

    public function testTheFilesTogetherMayNotComeToMoreThanTheLimit(): void
    {
        $entries = [['name' => 'theme.json', 'data' => '{}']];
        foreach ([40_000, 40_000, 19_998] as $i => $bytes) {
            $entries[] = ['name' => "assets/{$i}.css", 'data' => str_repeat('a', $bytes)];
        }
        $this->extract(HandMadeZip::bytes($entries));
        self::assertSame(19_998, filesize($this->into . '/assets/2.css'), 'exactly the limit');

        $entries[] = ['name' => 'assets/last.css'];
        $this->emptyInto();
        $message = $this->refusalOf(HandMadeZip::bytes($entries));
        self::assertStringContainsString('too large', $message);
        self::assertStringContainsString('"assets/last.css"', $message);
    }

    public function testAZipLargerThanTheLimitIsNotOpened(): void
    {
        $message = $this->refusalOf(str_repeat('x', 1_000_001));
        self::assertStringContainsString('The zip is too large', $message);
    }

    public function testWhatIsNoZipSaysSo(): void
    {
        $zip = HandMadeZip::bytes([['name' => 'theme.json', 'data' => str_repeat('{}', 50)]]);
        foreach (['', 'hello', "\x1f\x8b\x08\0", 'GIF89a' . $zip] as $bytes) {
            self::assertSame('This file is not a zip.', $this->refusalOf($bytes));
        }
        foreach (['PK', substr($zip, 0, 60), substr($zip, 0, -5), substr($zip, 0, 40) . substr($zip, 50)] as $bytes) {
            self::assertStringContainsString('damaged or incomplete', $this->refusalOf($bytes));
        }
        // The list at the end is whole, and what is in front of the file itself sends the reader past the end.
        $zip = HandMadeZip::bytes([['name' => 'theme.json'], ['name' => 'assets/a.css']]);
        $zip = substr_replace($zip, "\xff\xff", (int) strpos($zip, "PK\3\4", 4) + 26, 2);
        self::assertStringContainsString('"assets/a.css" is damaged', $this->refusalOf($zip));

        $this->expectException(ThemeArchiveRefused::class);
        $this->reader()->extract($this->base . '/nothing.zip', $this->into);
    }

    public function testAZipWithNoThemeInItSaysSo(): void
    {
        $zips = [
            [],
            [['name' => 'templates/a.twig']],
            [['name' => 'aurora/templates/a.twig']],
            [['name' => 'themes/aurora/theme.json']],
            [['name' => 'aurora/theme.json'], ['name' => 'boreal/theme.json']],
            [['name' => 'aurora/theme.json'], ['name' => 'Aurora/templates/a.twig']],
            [['name' => 'Theme.json']],
            [['name' => '__MACOSX/theme.json']],
            [['name' => 'theme.json/', 'data' => '']],
        ];
        foreach ($zips as $entries) {
            self::assertSame(self::NOT_A_THEME, $this->refusalOf(HandMadeZip::bytes($entries)));
        }
    }

    public function testWithoutPhpsZipExtensionItSaysSo(): void
    {
        $script = 'namespace Thallo\Render\Themes\Archive;'
            . 'function class_exists(string $c): bool { return $c !== "ZipArchive"; }'
            . 'require $argv[1];'
            . 'try { (new ThemeArchiveReader(9, 9, 9))->extract("x.zip", $argv[2]); }'
            . 'catch (ThemeArchiveRefused $e) { echo $e->getMessage(); }';
        $autoload = dirname(__DIR__, 3) . '/vendor/autoload.php';
        $args = array_map(escapeshellarg(...), [PHP_BINARY, '-r', $script, $autoload, $this->into]);
        self::assertStringContainsString("PHP's zip extension", (string) shell_exec(implode(' ', $args)));
    }

    public function testAFinderZipWorks(): void
    {
        $this->extract(HandMadeZip::bytes([
            ['name' => 'My theme 2/', 'data' => '', 'mode' => 0040755],
            ['name' => 'My theme 2/.DS_Store'],
            ['name' => '__MACOSX/My theme 2/._.DS_Store'],
            ['name' => 'My theme 2/theme.json', 'data' => '{}'],
            ['name' => '__MACOSX/My theme 2/._theme.json'],
            ['name' => 'My theme 2/templates/', 'data' => '', 'mode' => 0040755],
            ['name' => 'My theme 2/templates/a.twig', 'data' => 'A'],
            ['name' => '__MACOSX/My theme 2/templates/._a.twig'],
        ]));
        self::assertSame(['templates/a.twig', 'theme.json'], $this->written());
        self::assertSame('A', file_get_contents($this->into . '/templates/a.twig'));
    }

    public function testAnExplorerZipWithBackslashesWorks(): void
    {
        $windows = ['system' => 0, 'mode' => 0];
        $this->extract(HandMadeZip::bytes([
            ['name' => 'aurora\\', 'data' => ''] + $windows,
            ['name' => 'aurora\\theme.json'] + $windows,
            ['name' => 'aurora\\templates\\blocks\\hero.twig'] + $windows,
            ['name' => 'aurora\\assets\\site.css'] + $windows,
        ]));
        self::assertSame(['assets/site.css', 'templates/blocks/hero.twig', 'theme.json'], $this->written());
    }

    public function testAZipWithItsFilesAtTheTopWorks(): void
    {
        $zip = new \ZipArchive();
        $zip->open($this->base . '/plain.zip', \ZipArchive::CREATE);
        $css = random_bytes(60_000);
        $zip->addFromString('theme.json', '{}');
        $zip->addFromString('screenshot.jpg', 'jpg');
        $zip->addFromString('assets/site.css', $css);
        $zip->close();
        self::assertSame([], $this->reader()->extract($this->base . '/plain.zip', $this->into));
        self::assertSame(['assets/site.css', 'screenshot.jpg', 'theme.json'], $this->written());
        self::assertSame($css, file_get_contents($this->into . '/assets/site.css'));
    }

    public function testDocumentationAndLicencesAreAllowedUnderAssets(): void
    {
        $names = [
            'LICENSE', 'README.md', 'assets/fonts/COPYING', 'assets/fonts/LICENCE', 'assets/fonts/NOTICE',
            'assets/fonts/OFL', 'assets/fonts/OFL.txt', 'assets/fonts/PROVENANCE.md', 'changes.txt', 'theme.json',
        ];
        $this->extract(HandMadeZip::bytes(array_map(static fn (string $n): array => ['name' => $n], $names)));
        self::assertSame($names, $this->written());
    }

    public function testMarkdownUnderTemplatesIsRefused(): void
    {
        foreach (['templates/README.md', 'templates/LICENSE', 'templates/a.css', 'templates/a.TWIG'] as $name) {
            $message = $this->refusalOf(HandMadeZip::bytes([['name' => 'theme.json'], ['name' => $name]]));
            self::assertStringContainsString("\"{$name}\" is not a template", $message);
        }
    }

    public function testTheDiskOnlyTemplatesAreLeftOut(): void
    {
        $entries = [['name' => 'a/theme.json'], ['name' => 'a/templates/blocks/hero.twig']];
        $diskOnly = [];
        foreach (array_keys(TemplatePolicy::DISK_ONLY_TEMPLATES) as $name) {
            $entries[] = ['name' => 'a/templates/' . $name];
            $diskOnly[] = 'templates/' . $name;
        }
        self::assertSame($diskOnly, $this->extract(HandMadeZip::bytes($entries)), 'and it says so');
        self::assertSame(['templates/blocks/hero.twig', 'theme.json'], $this->written());

        // The same file to a disk that ignores capitals.
        $this->emptyInto();
        $entries = [['name' => 'theme.json'], ['name' => 'templates/Blocks/HTML.twig']];
        self::assertSame(['templates/Blocks/HTML.twig'], $this->extract(HandMadeZip::bytes($entries)));
        self::assertSame(['theme.json'], $this->written());
    }

    public function testHiddenFilesArePassedOver(): void
    {
        $names = ['.htaccess', 'assets/.user.ini', '.git/config', 'templates/.x.php', 'assets/.a.css'];
        $entries = array_map(static fn (string $n): array => ['name' => $n], ['theme.json', ...$names]);
        self::assertSame([], $this->extract(HandMadeZip::bytes($entries)));
        self::assertSame(['theme.json'], $this->written());
    }

    public function testFilesAndFoldersGetRightsOfTheirOwn(): void
    {
        $bytes = HandMadeZip::bytes([
            ['name' => 'theme.json', 'mode' => 0106777],
            ['name' => 'assets/js/a.js', 'mode' => 0100000],
        ]);
        foreach ([0, 0077] as $mask) {
            $umask = umask($mask);
            try {
                $this->extract($bytes);
            } finally {
                umask($umask);
            }
            clearstatcache();
            $rights = ['theme.json' => 0644, 'assets/js/a.js' => 0644, 'assets' => 0755, 'assets/js' => 0755];
            foreach ($rights as $path => $mode) {
                self::assertSame(decoct($mode), decoct(fileperms($this->into . '/' . $path) & 07777), $path);
            }
            $this->emptyInto();
        }
    }

    public function testAFolderThatIsNotThereOrNotEmptyIsLeftAlone(): void
    {
        $zip = $this->zip(HandMadeZip::bytes([['name' => 'theme.json']]));
        file_put_contents($this->into . '/mine', 'mine');
        foreach ([$this->into, $this->base . '/nowhere'] as $into) {
            try {
                $this->reader()->extract($zip, $into);
                self::fail('It wrote into a folder it cannot give back empty.');
            } catch (\LogicException) {
                self::assertDirectoryDoesNotExist($this->base . '/nowhere');
                self::assertSame(['mine'], $this->written());
            }
        }
    }

    public function testAFolderThatCannotBeWrittenIsNotTheZipsFault(): void
    {
        $zip = $this->zip(HandMadeZip::bytes([['name' => 'theme.json']]));
        chmod($this->into, 0555);
        if (is_writable($this->into)) {
            self::markTestSkipped('This user is not held back by file permissions.');
        }
        try {
            $this->reader()->extract($zip, $this->into);
            self::fail('Nothing could be written.');
        } catch (\RuntimeException $e) {
            self::assertNotInstanceOf(ThemeArchiveRefused::class, $e);
        }
        self::assertSame([], $this->written());
    }

    public function testEveryFileOfTheShippedThemeIsAllowed(): void
    {
        $root = dirname(__DIR__, 3) . '/packages/thallo-render/themes/default/';
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
        );
        $count = 0;
        foreach ($files as $file) {
            $path = substr($file->getPathname(), strlen($root));
            if (!ThemeArchiveRules::passedOver($path)) {
                self::assertNull(ThemeArchiveRules::refusal($path), $path);
                $count++;
            }
        }
        self::assertGreaterThan(80, $count);
    }

    private function reader(): ThemeArchiveReader
    {
        return new ThemeArchiveReader(maxZipBytes: 1_000_000, maxUnpackedBytes: 100_000, maxFiles: 20);
    }

    private function zip(string $bytes): string
    {
        file_put_contents($this->base . '/theme.zip', $bytes);
        return $this->base . '/theme.zip';
    }

    /** @return list<string> */
    private function extract(string $bytes): array
    {
        return $this->reader()->extract($this->zip($bytes), $this->into);
    }

    /** The message, once it is sure that nothing is left, nothing is outside and PHP said nothing. */
    private function refusalOf(string $bytes): string
    {
        $zip = $this->zip($bytes);
        $before = $this->everything();
        $warnings = [];
        set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
            if ((error_reporting() & $level) !== 0) {
                $warnings[] = $message;
            }
            return true;
        });
        try {
            $this->reader()->extract($zip, $this->into);
            self::fail('The zip was accepted, and wrote: ' . implode(', ', $this->written()));
        } catch (ThemeArchiveRefused $e) {
            self::assertSame([], $warnings);
            self::assertSame($before, $this->everything());
            self::assertFileDoesNotExist('/tmp/evil.twig');
            return $e->getMessage();
        } finally {
            restore_error_handler();
        }
    }

    /** @return list<string> every path below the test's own folder, three levels above `into` */
    private function everything(): array
    {
        exec('find ' . escapeshellarg($this->base), $paths);
        sort($paths);
        return $paths;
    }

    /** @return list<string> the files in `into` */
    private function written(): array
    {
        exec('cd ' . escapeshellarg($this->into) . ' && find . ! -type d', $paths);
        $paths = array_map(static fn (string $path): string => substr($path, 2), $paths);
        sort($paths);
        return $paths;
    }

    private function emptyInto(): void
    {
        exec('rm -rf ' . escapeshellarg($this->into));
        mkdir($this->into, 0755);
    }
}
