<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render;

use PHPUnit\Framework\TestCase;
use Thallo\Render\Themes\Archive\ThemePartsRefused;
use Thallo\Render\Themes\Archive\ThemePartsWriter;

/** The blocks and pages made for a zip go into the copy of the theme, and are searched for the site's ids last. */
final class ThemePartsWriterTest extends TestCase
{
    private string $folder = '';

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/thallo-parts-' . bin2hex(random_bytes(4));
        mkdir("{$this->folder}/templates/blocks", 0700, true);
        file_put_contents("{$this->folder}/theme.json", '{}');
        file_put_contents("{$this->folder}/templates/blocks/card.twig", "card\n{{ block.data.title }}");
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->folder));
    }

    public function testTheFilesAndPicturesGoInAndEachIsFingerprinted(): void
    {
        $writer = new ThemePartsWriter(
            ['pages/home.json' => '{"format":1}', 'blocks/card.json' => '{"format":1,"label":"Card"}'],
            ['assets/img/abc.png' => self::picture('PNG')],
            static fn (string $file): array => [],
            ['templates/blocks/card.twig'],
        );
        self::assertSame(['assets/img/abc.png', 'blocks/card.json', 'pages/home.json'], $writer->into($this->folder));
        self::assertSame('PNG', file_get_contents("{$this->folder}/assets/img/abc.png"));
        self::assertSame([
            'assets/img/abc.png' => hash('sha256', 'PNG'),
            'blocks/card.json' => hash('sha256', '{"format":1,"label":"Card"}'),
            'pages/home.json' => hash('sha256', '{"format":1}'),
            'templates/blocks/card.twig' => hash('sha256', "card\n{{ block.data.title }}"),
            'theme.json' => hash('sha256', '{}'),
        ], $writer->digests());
    }

    public function testAPictureThatIsNotWhatWasReadStopsIt(): void
    {
        $writer = new ThemePartsWriter(
            ['pages/home.json' => '{}'],
            [
                'assets/img/a.png' => ['uuid' => 'pic000000001', 'size' => 3, 'sha256' => hash('sha256', 'PNG'),
                    'bytes' => static fn (): string => 'PNG again'],
                'assets/img/b.png' => ['uuid' => 'pic000000002', 'size' => 3, 'sha256' => hash('sha256', 'PNG'),
                    'bytes' => static fn (): ?string => null],
            ],
            static fn (string $file): array => [],
        );
        try {
            $writer->into($this->folder);
            self::fail('A picture that changed went into the zip.');
        } catch (ThemePartsRefused $e) {
            self::assertTrue($e->isChange);
            self::assertSame(['picture pic000000001', 'picture pic000000002'], $e->list);
        }
        self::assertFileDoesNotExist("{$this->folder}/pages/home.json");
    }

    public function testAnIdInAFileOrAnAccompanyingTemplateStopsItAndIsNamed(): void
    {
        $searched = [];
        $writer = new ThemePartsWriter(
            ['pages/home.json' => '{"title":"See abcdefghijkl"}'],
            [],
            static function (string $file) use (&$searched): array {
                $searched[] = $file;
                $at = match (true) {
                    str_contains($file, '"title"') => 'title',
                    str_contains($file, 'block.data') => 'line 2',
                    default => null,
                };
                return $at === null ? [] : [['kind' => 'entry', 'id' => 'abcdefghijkl', 'at' => $at]];
            },
            ['templates/blocks/card.twig'],
        );
        try {
            $writer->into($this->folder);
            self::fail('An id of the site went into the zip.');
        } catch (ThemePartsRefused $e) {
            self::assertFalse($e->isChange);
            self::assertSame([
                'pages/home.json, title: an id of this site (entry)',
                'templates/blocks/card.twig, line 2: an id of this site (entry)',
            ], $e->list);
        }
        // theme.json is the theme's own, not made for the zip: it is not searched.
        self::assertSame(['{"title":"See abcdefghijkl"}', "card\n{{ block.data.title }}"], $searched);
    }

    /** What is not looked at is not "none found"; a file of the theme's that is taken the place of is said. */
    public function testAFileThatCannotBeReadIsNoneFoundAndAReplacedOneIsSaid(): void
    {
        mkdir("{$this->folder}/blocks");
        file_put_contents("{$this->folder}/blocks/card.json", '{"format":1,"label":"Theirs"}');
        $writer = new ThemePartsWriter(
            ['blocks/card.json' => '{"format":1,"label":"Ours"}'],
            [],
            static fn (string $file): array => [],
            ['templates/blocks/gone.twig'],
        );
        try {
            $writer->into($this->folder);
            self::fail('A template that was never read was taken for one without ids.');
        } catch (ThemePartsRefused $e) {
            // Not in the zip, as a link the copy leaves out is not: named, so the owner can put the file there.
            self::assertTrue($e->isMissing);
            self::assertSame(['templates/blocks/gone.twig'], $e->list);
        }
        self::assertSame(['blocks/card.json'], $writer->replaced());
    }

    /** A file is written inside the copy, in the folders a theme's parts go in, or not at all. */
    public function testNoFileIsWrittenOutsideTheCopy(): void
    {
        foreach (['pages/../../x.json', '/etc/x', 'templates/index.twig', 'pages/.json'] as $path) {
            try {
                (new ThemePartsWriter([$path => '{}'], [], static fn (string $file): array => []))
                    ->into($this->folder);
                self::fail("{$path} was written.");
            } catch (\RuntimeException $e) {
                self::assertStringContainsString('is no place in a theme', $e->getMessage(), $path);
            }
        }
    }

    /** @return array{uuid: string, size: int, sha256: string, bytes: \Closure(): ?string} */
    private static function picture(string $bytes): array
    {
        return ['uuid' => 'pic000000001', 'size' => strlen($bytes), 'sha256' => hash('sha256', $bytes),
            'bytes' => static fn (): string => $bytes];
    }
}
