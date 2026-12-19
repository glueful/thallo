<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\StarterPages;

use Symfony\Component\Console\Tester\CommandTester;
use Thallo\Contracts\Style\StyleTargets;
use Thallo\Contracts\ThemeBlocks\ThemePartsReader;
use Thallo\Core\Tests\Integration\ThemeChanges\ReviewedThemes;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\ThemeFixture;
use Thallo\Render\Console\ThemeCheckCommand;
use Thallo\Render\Console\ThemeInstallCommand;
use Thallo\Render\RenderContextExtension;
use Thallo\Render\ThemeLocator;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\TwigFactory;

/**
 * The example in "Make your own theme" is built from the guide's own Markdown, checked as a zip and
 * installed, so the guide cannot show files that Thallo refuses.
 */
final class ThemeGuideExampleTest extends AppTestCase
{
    use ReviewedThemes;

    private const GUIDE = __DIR__ . '/../../../docs/guides/13-make-a-theme.md';

    private ?string $zip = null;

    protected function tearDown(): void
    {
        if ($this->zip !== null) {
            @unlink($this->zip);
        }
        $this->removeReviewedThemes();
        parent::tearDown();
    }

    /**
     * Every fenced block whose line before it names a file of the theme, as "In `blocks/x.json`:".
     *
     * @return array<string,string> path in the theme => contents
     */
    private static function filesInTheGuide(): array
    {
        $guide = (string) file_get_contents(self::GUIDE);
        preg_match_all(
            '/^[^\n]*`((?:blocks|pages|templates\/blocks)\/[a-z0-9_-]+\.(?:json|twig))`:[ \t]*\n\n?'
                . '```[a-z]+\n(.*?)\n```/ms',
            $guide,
            $found,
            PREG_SET_ORDER,
        );
        $files = [];
        foreach ($found as [, $path, $contents]) {
            self::assertArrayNotHasKey($path, $files, "{$path} is shown twice in the guide");
            $files[$path] = $contents . "\n";
        }
        return $files;
    }

    /** A picture for each one a page names, which the guide asks the reader to bring. */
    private static function pictures(array $files): array
    {
        $pictures = [];
        foreach ($files as $path => $contents) {
            if (!str_starts_with($path, 'pages/')) {
                continue;
            }
            preg_match_all('/"(?:theme_asset|preview)":\s*"([^"]+)"/', $contents, $named);
            foreach ($named[1] as $picture) {
                $image = imagecreatetruecolor(8, 6);
                imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 120, 40));
                ob_start();
                match (strtolower(pathinfo($picture, PATHINFO_EXTENSION))) {
                    'png' => imagepng($image),
                    'jpg', 'jpeg' => imagejpeg($image),
                    default => self::fail("Make a picture of this kind for the test: {$picture}"),
                };
                $pictures["assets/{$picture}"] = (string) ob_get_clean();
            }
        }
        return $pictures;
    }

    public function testTheGuidesBlockAndStarterPageAreCheckedAndInstalled(): void
    {
        $files = self::filesInTheGuide();
        self::assertSame(
            ['blocks/myshop_offer.json', 'pages/home.json', 'templates/blocks/myshop_offer.twig'],
            array_keys(self::sorted($files)),
            'the guide shows the block, its template and the starter page',
        );
        $pictures = self::pictures($files);
        self::assertNotSame([], $pictures, 'the page uses a picture of the theme');

        $this->zip = sys_get_temp_dir() . '/guide-' . bin2hex(random_bytes(6)) . '.zip';
        $zip = new \ZipArchive();
        $zip->open($this->zip, \ZipArchive::CREATE);
        $theme = $files + $pictures + [
            'theme.json' => ThemeFixture::json('my-shop'),
            'templates/a.twig' => 'a',
            'assets/site.css' => '.a {}',
        ];
        foreach ($theme as $path => $contents) {
            $zip->addFromString($path, $contents);
        }
        $zip->close();

        $this->nextRequest();
        $check = new CommandTester($this->container()->get(ThemeCheckCommand::class));
        $exit = $check->execute(['name' => $this->zip]);
        $said = $check->getDisplay();
        self::assertSame(0, $exit, $said);
        self::assertStringContainsString('Offer', $said);
        self::assertStringContainsString('Shop home', $said);
        self::assertStringNotContainsString('Give the block a prefix', $said);

        $name = $this->free();
        $this->nextRequest();
        $install = new CommandTester($this->container()->get(ThemeInstallCommand::class));
        $exit = $install->execute(['zip' => $this->zip, '--name' => $name, '--yes' => true], ['interactive' => false]);
        self::assertSame(0, $exit, $install->getDisplay());

        $this->nextRequest();
        $installed = $this->container()->get(ThemeResolver::class)->resolve($name);
        self::assertNotNull($installed);
        $parts = $this->container()->get(ThemePartsReader::class)->read($installed->dir);
        self::assertSame(['myshop_offer'], array_keys($parts->blocks));
        self::assertSame(['home'], array_keys($parts->pages));
        self::assertSame([], $parts->problems);
        $settings = ['spacing', 'colors', 'radius'];
        self::assertSame($settings, $parts->blocks['myshop_offer']->styleCapabilities);
        self::assertSame(StyleTargets::root('box', $settings), $parts->blocks['myshop_offer']->styleTargets);

        // The template draws, and a link an editor types is only used where it is safe.
        $twig = (new TwigFactory(
            new ThemeLocator($name, $this->themesDir(), null, [], $this->container()->get(ThemeResolver::class)),
            $this->container()->get(RenderContextExtension::class),
            $this->appContext()->getBasePath() . '/storage/cache/twig',
        ))->environment();
        $draw = static fn (string $url): string => $twig->createTemplate('{{ blocks(list) }}')->render(['list' => [[
            'id' => 'b1', 'type' => 'myshop_offer', 'data' => ['headline' => 'This week only', 'url' => $url],
            'settings' => [],
        ]]]);
        self::assertStringContainsString('href="/shop"', $draw('/shop'));
        $unsafe = $draw('javascript:alert(1)');
        self::assertStringContainsString('href="#"', $unsafe);
        self::assertStringContainsString('This week only', $unsafe);
        self::assertStringNotContainsString('javascript:', $unsafe);
    }

    /** @param array<string,string> $files */
    private static function sorted(array $files): array
    {
        ksort($files);
        return $files;
    }
}
