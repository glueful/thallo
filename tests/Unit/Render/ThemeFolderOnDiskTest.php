<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render;

use PHPUnit\Framework\TestCase;
use Thallo\Contracts\ThemeBlocks\ThemeParts;
use Thallo\Contracts\ThemeBlocks\ThemePartsReader;
use Thallo\Render\Themes\ThemeFolderOnDisk;

/** The picture on a page's card is found from that page's file alone: a public request asks for it. */
final class ThemeFolderOnDiskTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/folder-' . bin2hex(random_bytes(6));
        mkdir("{$this->dir}/pages", 0777, true);
        mkdir("{$this->dir}/assets/img", 0777, true);
        file_put_contents("{$this->dir}/assets/img/a.png", 'png');
        file_put_contents("{$this->dir}/assets/img/a.svg", '<svg/>');
        $page = static fn (array $more): string => (string) json_encode(['format' => 1, 'label' => 'P'] + $more);
        file_put_contents("{$this->dir}/pages/home.json", $page(['preview' => 'img/a.png', 'blocks' => []]));
        file_put_contents("{$this->dir}/pages/plain.json", $page(['blocks' => []]));
        file_put_contents("{$this->dir}/pages/vector.json", $page(['preview' => 'img/a.svg']));
        file_put_contents("{$this->dir}/pages/away.json", $page(['preview' => '../theme.json']));
        $newer = (string) json_encode(['format' => 2, 'preview' => 'img/a.png']);
        file_put_contents("{$this->dir}/pages/newer.json", $newer);
        file_put_contents("{$this->dir}/pages/broken.json", '{');
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    private function folder(): ThemeFolderOnDisk
    {
        $never = new class implements ThemePartsReader {
            public function read(string $dir): ThemeParts
            {
                throw new \LogicException('The whole theme is read.');
            }
        };
        return new ThemeFolderOnDisk('shop', $this->dir, $never);
    }

    public function testItReadsThePagesOwnFileAndNothingElse(): void
    {
        $folder = $this->folder();
        self::assertSame(realpath("{$this->dir}/assets/img/a.png"), $folder->previewFile('home'));
        $url = $folder->previewUrl('home');
        self::assertMatchesRegularExpression('~^/_thallo/theme-page-preview/shop/home\?v=\d+$~', (string) $url);
    }

    public function testNothingWhereThereIsNoPictureToServe(): void
    {
        $folder = $this->folder();
        foreach (['plain', 'vector', 'away', 'newer', 'broken', 'nosuch', '..', 'Home', '../pages/home'] as $page) {
            self::assertNull($folder->previewFile($page), $page);
            self::assertNull($folder->previewUrl($page), $page);
        }
    }
}
