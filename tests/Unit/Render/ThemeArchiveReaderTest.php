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

    /**
     * @return iterable<string, array{list<array<string, mixed>>, string, string, 3?: ?string}> the entries,
     *         the name shown, what is said of it, and what is said when all of it is in one more folder,
     *         where that differs; null: nothing is wrong with it there
     */
    public static function hostile(): iterable
    {
        $case = static fn (string $name, string $says, ?string $shown = null): array
            => [[['name' => $name]], $shown ?? $name, $says];
        $out = "leads out of the theme's folder";
        $empty = 'has an empty part in its path';
        $character = 'has a character in its name that is not allowed';
        $damaged = 'is damaged';

        yield 'climbing' => $case('../../evil.twig', $out);
        yield 'climbing from inside' => $case('templates/../../evil.twig', $out);
        yield 'climbing with a space' => $case('templates/.. /evil.twig', $empty);
        yield 'climbing out of __MACOSX' => $case('__MACOSX/../../evil.twig', $out);
        yield 'climbing as a hidden file' => $case('../.evil', $out);
        yield 'a climbing folder' => $case('../evil/', $out);
        yield 'absolute' => [...$case('/tmp/evil.twig', $out), $empty];
        yield 'drive letter' => $case('C:/evil.twig', $out);
        yield 'drive letter and no slash' => $case('c:evil.twig', $out);
        yield 'another computer' => [...$case('\\\\host\\evil.twig', $out, '//host/evil.twig'), $empty];
        yield 'backslash-climbing' => $case('templates\\..\\..\\evil.twig', $out, 'templates/../../evil.twig');
        yield 'an empty part' => $case('templates//a.twig', $empty);
        yield 'a dot part' => $case('templates/./a.twig', $empty);
        yield 'no name' => [[['name' => '', 'data' => '']], '', $empty, null];

        $one = static fn (array $about, string $says, string $name = 'assets/a.css'): array
            => [[['name' => $name] + $about], $name, $says];
        $link = ['data' => '/etc/passwd', 'mode' => HandMadeZip::LINK];
        yield 'symlink' => $one($link, 'is a link');
        yield 'symlink from another system' => $one(['system' => 0] + $link, 'is a link');
        yield 'symlink to a folder' => $one($link, 'is a link', 'assets/a/');
        yield 'hidden symlink' => $one($link, 'is a link', 'assets/.a');
        foreach (['device' => 0020666, 'disk' => 0060666, 'pipe' => 0010644, 'socket' => 0140755] as $kind => $mode) {
            yield $kind => $one(['mode' => $mode], 'is neither a file nor a folder');
        }
        yield 'a folder with a file\'s name' => $one(['mode' => 0040755, 'data' => ''], $damaged);
        yield 'a folder that holds data' => $one([], $damaged, 'assets/a/');
        yield 'a folder that hides its data' => $one(['size' => 0, 'crc' => 0, 'data' => 'hidden'], $damaged, 'a/');

        yield 'encrypted' => $one(['flags' => 1], 'is protected with a password');
        yield 'another compression' => $one(['method' => 12, 'stored' => 'BZh9'], 'is compressed in a way');

        $two = static fn (string $a, string $b, string $says, ?string $shown = null): array
            => [[['name' => $a], ['name' => $b]], $shown ?? $b, $says];
        yield 'case twins' => $two('assets/a.css', 'assets/A.css', 'differs only in capitals from "assets/a.css"');
        yield 'case twins in folders' => $two(
            'assets/i/a.png',
            'assets/I/b.png',
            'is in a folder that differs only in capitals from "assets/i"',
        );
        yield 'one name twice' => $two('assets/a.css', 'assets/a.css', 'is there twice');
        yield 'twice, once by backslash' => $two('assets/a.css', 'assets\\a.css', 'is there twice', 'assets/a.css');
        yield 'a file, then a folder' => $two(
            'assets/a.css',
            'assets/a.css/b.css',
            'needs a folder where there is a file, "assets/a.css"',
        );
        yield 'a folder, then a file' => $two('assets/a.css/b.css', 'assets/a.css', 'is also the name of a folder');

        yield 'a space' => $case('assets/my photo.png', $character);
        yield 'a space at the end' => $case('templates/a.twig ', $character);
        yield 'an accent' => $case("assets/caf\u{e9}.png", $character);
        yield 'the same accent in two parts' => $case("assets/cafe\u{301}.png", $character);
        yield 'not UTF-8' => $case("assets/caf\xe9.png", $character, 'assets/caf?.png');
        yield 'NUL' => $case("assets/a.css\0.php", $character, 'assets/a.css .php');
        yield 'control and direction characters' => $case(
            "assets/a\e[31m\n\u{202e}gnp.css",
            $character,
            'assets/a?[31m??gnp.css',
        );
        $long = 'has a path that is too long or has too many folders';
        yield 'a long name' => $case('assets/' . str_repeat('a', 300) . 'end.css', $long, 'aaaend.css');
        yield 'a deep path' => $case('assets/' . str_repeat('a/', 40) . 'a.css', $long, 'a/a/a/a.css');

        foreach (['x.php', 'x.PHP', 'x.phtml', 'x.phar', 'x.php8', 'x.php.css', 'x.pHp5.txt', 'x.pht'] as $php) {
            yield $php => $case("assets/{$php}", 'is a PHP file');
        }
        yield 'PHP at the root' => $case('functions.php', 'is a PHP file');
        yield 'PHP among the templates' => $case('templates/x.php', 'is a PHP file');
        yield 'PHP named as a template' => $case('templates/x.php.twig', 'is a PHP file');
        yield 'PHP named as a licence' => $case('LICENSE.php', 'is a PHP file');
        yield 'PHP named as a licence, with a suffix' => $case('assets/LICENSE-MIT.php', 'is a PHP file');

        $kind = 'is not a kind of file a theme may hold';
        yield 'a program' => $case('assets/run.sh', $kind);
        yield 'no extension' => $case('assets/run', $kind);
        yield 'HTML' => $case('assets/page.html', $kind);
        yield 'a program named as a licence' => $case('assets/LICENSE.sh', $kind);
        yield 'a program named as a licence, with a suffix' => $case('assets/LICENSE-MIT.sh', $kind);
        yield 'a name that only starts as a licence' => $case('assets/LICENSES', $kind);

        yield 'a template outside its folder' => $case('page.twig', 'is not part of a theme');
        yield 'a folder in capitals' => $case('Templates/a.twig', 'is not part of a theme');
        yield 'another folder' => $case('src/site.css', 'is not part of a theme');
        yield 'text in another folder' => $case('src/notes.txt', 'is not part of a theme');
        yield 'a font at the root' => $case('a.woff2', 'is not part of a theme');

        $data = str_repeat('a', 300_000);
        yield 'a lying size' => $one(['data' => $data, 'size' => 10], 'goes past that');
        yield 'a lying size, stored' => $one(['data' => $data, 'size' => 10, 'method' => 0], 'goes past that');
        yield 'too much at once' => $one(['data' => $data], 'goes past that');
        yield 'less than it says' => $one(['size' => 50], $damaged);
        yield 'more than it says' => $one(['data' => str_repeat('a', 500), 'size' => 50], $damaged);
        yield 'another checksum' => $one(['crc' => 7], $damaged);
        yield 'broken compression' => $one(['data' => 'abc', 'stored' => "\xff\xff\xff"], $damaged);
    }

    /** @param list<array<string, mixed>> $entries */
    #[DataProvider('hostile')]
    public function testAHostileZipIsRefusedAndLeavesNothing(
        array $entries,
        string $name,
        string $says,
        ?string $inFolder = '',
    ): void {
        // A good file first, so that a refusal while writing has something to take away.
        $good = [['name' => 'theme.json', 'data' => '{}'], ['name' => 'assets/0.css']];
        $message = $this->refusalOf(HandMadeZip::bytes([...$good, ...$entries]));
        self::assertStringContainsString("{$name}\" {$says}", $message);
        self::assertSame(1, preg_match('//u', $message));
        self::assertLessThan(500, strlen($message));

        $wrapped = [];
        foreach ([...$good, ...$entries] as $entry) {
            $wrapped[] = ['name' => 'My theme/' . $entry['name']] + $entry;
        }
        if ($inFolder === null) {
            $this->extract(HandMadeZip::bytes($wrapped));
            self::assertSame(['assets/0.css', 'theme.json'], $this->written());
            return;
        }
        $message = $this->refusalOf(HandMadeZip::bytes($wrapped));
        self::assertStringContainsString("{$name}\" " . ($inFolder === '' ? $says : $inFolder), $message);
        if (strlen($entries[0]['name']) < 90) { // a longer one is shown by its end
            self::assertStringContainsString('"My theme/', $message);
        }
    }

    public function testAZipThatListsTooMuchIsNotOpened(): void
    {
        $hidden = static fn (int $count, array $first = []): array => [
            ['name' => 'theme.json'] + $first,
            ...array_map(static fn (int $i): array => ['name' => ".git/{$i}", 'data' => ''], range(2, $count)),
        ];
        $zip = HandMadeZip::bytes($hidden(200));
        $this->extract($zip);
        self::assertSame(['theme.json'], $this->written(), 'ten for each file that is allowed');
        $this->emptyInto();

        $says = 'lists too many files and folders';
        $more = HandMadeZip::bytes($hidden(201));
        self::assertStringContainsString($says, $this->refusalOf($more));
        // What the end of the zip says of the count is not believed.
        $end = strlen($more) - 22;
        $lie = substr_replace($more, "\1\0\1\0", $end + 8, 4);
        self::assertStringContainsString($says, $this->refusalOf($lie));
        // The list is read again for every end there is.
        $end = substr($zip, -22);
        $twoEnds = $this->refusalOf($zip . $end);
        self::assertStringContainsString('damaged or incomplete', $twoEnds);
        // With the long form of the end in front, the reader does not look at the short one's disk numbers.
        ['entries' => $entries, 'size' => $size, 'start' => $start] = unpack('ventries/Vsize/Vstart', $end, 10);
        $long = pack('VPvvVVPPPP', 0x06064b50, 44, 45, 45, 0, 0, $entries, $entries, $size, $start);
        $pointer = pack('VVPV', 0x07064b50, 0, strlen($zip) - 22, 1);
        $short = pack('VvvvvVVv', 0x06054b50, 1, 1, 0xffff, 0xffff, 0xffffffff, 0xffffffff, 0);
        $twoEnds = $this->refusalOf(substr($zip, 0, -22) . $long . $pointer . $short . $pointer . $short);
        self::assertStringContainsString('damaged or incomplete', $twoEnds);
        // None is missed where one read ends and the next begins.
        for ($i = 0; $i < 60; $i++) {
            $data = ['data' => str_repeat('x', 55_000 + $i), 'method' => 0];
            self::assertStringContainsString($says, $this->refusalOf(HandMadeZip::bytes($hidden(201, $data))));
        }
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
            [['name' => 'aurora/my-theme.json']],
            // A file of the theme's own.
            [['name' => 'templates/a.twig'], ['name' => 'assets/theme.json']],
            [['name' => 'templates/theme.json'], ['name' => 'assets/data/theme.json']],
            [['name' => 'aurora/templates/a.twig'], ['name' => 'aurora/assets/data/theme.json']],
            [['name' => 'Theme.json']],
            [['name' => '__MACOSX/theme.json']],
            [['name' => 'theme.json/', 'data' => '']],
        ];
        foreach ($zips as $entries) {
            self::assertSame(self::NOT_A_THEME, $this->refusalOf(HandMadeZip::bytes($entries)));
        }
    }

    public function testAnImageMayHoldTheBytesThatMarkTheEndOfAZip(): void
    {
        $image = '';
        foreach (["\1\0\0\0", "\0\0\1\0", "\0\1\0\0", "\0\0\0\1", 'abcd'] as $next) {
            $image .= random_bytes(200) . "PK\5\6" . $next;
        }
        foreach ([0, 8] as $method) {
            $zip = HandMadeZip::bytes([
                ['name' => 'theme.json'],
                ['name' => 'assets/a.png', 'data' => $image, 'method' => $method],
            ]);
            self::assertSame(6, substr_count($zip, "PK\5\6"), 'as they are, compressed too');
            $this->extract($zip);
            self::assertSame($image, file_get_contents($this->into . '/assets/a.png'));
            $this->emptyInto();
        }
    }

    public function testAThemeFurtherDownIsPointedOut(): void
    {
        $zips = [
            'themes/aurora' => [['name' => 'themes/aurora/theme.json'], ['name' => 'themes/aurora/assets/a.css']],
            'aurora' => [['name' => 'README.txt'], ['name' => 'aurora/theme.json']],
            'Aurora' => [['name' => 'Aurora/theme.json'], ['name' => 'aurora/templates/a.twig']],
            // The one nearest the top.
            'boreal' => [
                ['name' => 'assets/theme.json'],
                ['name' => 'documentation/a/theme.json'],
                ['name' => 'boreal/theme.json'],
                ['name' => 'carina/theme.json'],
            ],
        ];
        foreach ($zips as $folder => $entries) {
            $message = $this->refusalOf(HandMadeZip::bytes($entries));
            self::assertStringContainsString("in the folder \"{$folder}\"", $message);
            self::assertStringNotContainsString('has no theme.json', $message);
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
            'COPYING-3', 'LICENSE', 'License-Apache-2.0', 'README.md',
            'assets/fonts/COPYING', 'assets/fonts/LICENCE', 'assets/fonts/LICENSE-MIT', 'assets/fonts/NOTICE',
            'assets/fonts/OFL', 'assets/fonts/OFL.txt', 'assets/fonts/PROVENANCE.md', 'assets/notice',
            'changes.txt', 'theme.json',
        ];
        $this->extract(HandMadeZip::bytes(array_map(static fn (string $n): array => ['name' => $n], $names)));
        self::assertSame($names, $this->written());
    }

    /** A zip has no folder for it, and a theme may be only CSS. */
    public function testAZipWithNoTemplatesIsAThemeWithNone(): void
    {
        $only = [['name' => 'theme/theme.json'], ['name' => 'theme/assets/a.css']];
        self::assertSame([], $this->extract(HandMadeZip::bytes($only)));
        self::assertSame(['assets/a.css', 'theme.json'], $this->written());
        self::assertDirectoryExists($this->into . '/templates');

        $this->emptyInto();
        $this->extract(HandMadeZip::bytes([...$only, ['name' => 'theme/templates/blocks/html.twig']]));
        self::assertSame(['.', '..'], scandir($this->into . '/templates'), 'the one there was is left out');
    }

    /** It is read whole, several times. */
    public function testAThemeJsonOfMoreThanOneMegabyteIsRefused(): void
    {
        $reader = new ThemeArchiveReader(maxZipBytes: 5_000_000, maxUnpackedBytes: 5_000_000, maxFiles: 20);
        $json = static fn (int $bytes): string => HandMadeZip::bytes([
            ['name' => 'theme.json', 'data' => str_repeat(' ', $bytes)],
            ['name' => 'assets/a.css', 'data' => str_repeat(' ', 1_100_000)],
        ]);
        $reader->extract($this->zip($json(1024 * 1024)), $this->into);
        $this->emptyInto();
        try {
            $reader->extract($this->zip($json(1024 * 1024 + 1)), $this->into);
            self::fail('it was accepted');
        } catch (ThemeArchiveRefused $e) {
            self::assertStringContainsString('"theme.json" is too large', $e->getMessage());
            self::assertSame(['.', '..'], scandir($this->into));
        }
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
        $names = [
            'Thumbs.db', 'assets/thumbs.DB', 'templates/Desktop.ini', "Icon\r", "assets/Icon\r",
            '.htaccess', 'assets/.user.ini', '.git/config', 'templates/.x.php', 'assets/.a.css',
        ];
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
            $rights = ['theme.json' => 0600, 'assets/js/a.js' => 0600, 'assets' => 0700, 'assets/js' => 0700];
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

    public function testTheZipRulesTakeThemAndStillRefuseOthers(): void
    {
        $paths = ['blocks/tile-1.json', 'pages/our_shop.json', 'theme.json'];
        $files = array_map(static fn (string $path): array => ['name' => "site/{$path}", 'data' => '{}'], $paths);
        self::assertSame([], $this->extract(HandMadeZip::bytes($files)));
        self::assertSame($paths, $this->written());
        foreach (['blocks/a.txt', 'pages/a/b.json', 'blocks/a.twig', 'blocks/9.json', 'pages/ab.JSON'] as $name) {
            self::assertNotNull(ThemeArchiveRules::refusal($name), $name);
        }
    }

    public function testPartLimitsAlsoApplyDuringExtraction(): void
    {
        $reader = new ThemeArchiveReader(1_000_000, 1_000_000, 200);
        foreach (['pages' => 51, 'blocks' => 101, 'large' => 1] as $folder => $count) {
            $files = [['name' => 'theme.json']];
            for ($i = 0; $i < $count; $i++) {
                $files[] = $folder === 'large'
                    ? ['name' => 'blocks/big.json', 'data' => str_repeat(' ', 262145)]
                    : ['name' => "{$folder}/item{$i}.json"];
            }
            try {
                $reader->extract($this->zip(HandMadeZip::bytes($files)), $this->into);
                self::fail('Expected a limit on ' . $folder);
            } catch (ThemeArchiveRefused $e) {
                self::assertStringContainsString(end($files)['name'], $e->getMessage());
                if ($folder === 'large') {
                    self::assertStringContainsString('256 KiB', $e->getMessage());
                }
                self::assertSame([], $this->written());
            }
        }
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

    public function testTheRulesHoldForOnePathOnItsOwn(): void
    {
        foreach (['assets/.a.css', '.DS_Store', '__MACOSX/a.txt', 'assets/__MACOSX/a.css', 'Thumbs.db'] as $path) {
            self::assertStringContainsString('hidden', (string) ThemeArchiveRules::refusal($path), $path);
        }
        self::assertStringContainsString('leads out', (string) ThemeArchiveRules::refusal('templates/../.a.twig'));
        $fonts = (string) ThemeArchiveRules::refusal('assets/a.eot');
        self::assertStringContainsString('woff2', $fonts);
        self::assertStringContainsString('md', $fonts);
    }

    public function testWhatClashesCanBeLeftOutAndTheRestKept(): void
    {
        $clashes = ThemeArchiveRules::clashes([
            'a' => 'assets/i/a.png',
            'b' => 'assets/I/b.png',
            'c' => 'assets/I/b.png/c.png', // only beside the one left out is it a clash of another kind
            'd' => 'assets/i/b.png',
            'e' => 'assets/i/A.png',
            'f' => 'assets/10',
            'g' => 'assets/i/a.png',
            'h' => 'assets/i',
        ]);
        self::assertSame(['b', 'c', 'e', 'g', 'h'], array_keys($clashes));
        self::assertStringContainsString('"assets/i/a.png"', $clashes['e']);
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
