<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Themes;

use Symfony\Component\Console\Tester\CommandTester;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Render\Console\ThemeCheckCommand;

final class ThemeCheckCommandTest extends AppTestCase
{
    use ThemeFolders;

    protected function tearDown(): void
    {
        $this->removeThemes();
        parent::tearDown();
    }

    public function testAThemeThatPassesExitsZeroAndSaysSo(): void
    {
        [$exit, $output] = $this->checkTheme($this->theme([
            'assets/menu.js' => '',
            'templates/index.twig' => '<script>x</script>',
            'templates/_tree.twig' => "{% if deep %}{% include '_tree.twig' %}{% endif %}",
        ]));

        self::assertSame(0, $exit);
        self::assertStringContainsString('passes', $output);
        self::assertStringContainsString('2 templates, 1 stylesheet, 0 fonts', $output);
        self::assertStringContainsString('templates/_tree.twig:1', $output);
        self::assertStringContainsString('assets/menu.js', $output);
        self::assertStringContainsString('templates/index.twig:1 <script> tag', $output);
    }

    public function testTheDefaultThemeIsTheShippedOne(): void
    {
        [$exit, $output] = $this->checkTheme('default');

        self::assertSame(0, $exit);
        self::assertStringContainsString('templates/blocks/shortcode.twig', $output);
    }

    public function testAThemeWithProblemsExitsOneAndNamesThePlace(): void
    {
        [$exit, $output] = $this->checkTheme($this->theme(['templates/index.twig' => "\n\n{{ a|shuffle }}"]));

        self::assertSame(1, $exit);
        self::assertStringContainsString('templates/index.twig:3 Filter "shuffle" is not allowed.', $output);
        self::assertStringNotContainsString('passes', $output);
    }

    /** Owners come here to learn why the site dropped a theme, and a template rule is not why. */
    public function testWhatStopsTheSiteIsListedApartFromTheTemplateRules(): void
    {
        $bad = ['templates/index.twig' => '{{ a|shuffle }}'];
        [$exit, $output] = $this->checkTheme($this->theme($bad, ['settings' => ['sidebar' => true]]));

        self::assertSame(1, $exit);
        self::assertMatchesRegularExpression(
            '/Stops the site using this theme:\s+theme\.json:1 .*sidebar.*'
                . 'Template rules \(these do not take a copied theme off the site\):\s+templates\/index\.twig:1 /s',
            $output,
        );
        self::assertStringContainsString('2 problems', $output);

        [$exit, $output] = $this->checkTheme($this->theme($bad));
        self::assertSame(1, $exit);
        self::assertStringNotContainsString('Stops the site', $output);
        self::assertStringContainsString('Template rules', $output);
        self::assertStringContainsString('It keeps its card', $output);
    }

    /** A warning is for the owner: the site, and the command's answer, stay as they were. */
    public function testACssWarningIsListedAndChangesNothingElse(): void
    {
        [$exit, $output] = $this->checkTheme($this->theme([
            'assets/site.css' => "\n.thallo-block { margin: 0 ! important; }",
        ]));

        self::assertSame(0, $exit);
        self::assertStringContainsString(
            "CSS to look at (these do not stop the site using the theme):\n  assets/site.css:2 !important on",
            $output,
        );
        self::assertStringNotContainsString('Stops the site', $output);
        self::assertStringContainsString('passes', $output);
    }

    /** The check did not finish, and the site serves the theme all the same. */
    public function testAStylesheetThatCannotBeReadIsListedApart(): void
    {
        $theme = $this->theme();
        $this->close($theme, 'assets/site.css');
        [$exit, $output] = $this->checkTheme($theme);

        self::assertSame(1, $exit);
        self::assertStringContainsString(
            "Could not be checked (the site uses the theme without them):\n  assets/site.css:1 cannot be read.",
            $output,
        );
        self::assertStringNotContainsString('Stops the site', $output);
        self::assertStringContainsString('It keeps its card', $output);
    }

    /** The site may serve such a theme with its page cache off; the command still says. */
    public function testACssProblemIsReportedWhateverThePageCacheDoes(): void
    {
        $theme = $this->theme(['assets/site.css' => "\n@import 'x.css';"]);
        $title = [true => 'Stops the site using this theme:', false => 'Stops the site using this theme once the page '
            . 'cache is on (RENDER_CACHE_ENABLED is off now):'];
        foreach ([true, false] as $cache) {
            $app = self::bootAppWithConfigOverride('render', ['theme' => 'default', 'cache_enabled' => $cache]);
            $tester = new CommandTester($app->getContainer()->get(ThemeCheckCommand::class));

            self::assertSame(1, $tester->execute(['name' => $theme]));
            self::assertStringContainsString(
                $title[$cache] . "\n  assets/site.css:2 @import",
                $tester->getDisplay(),
            );
        }
        self::resetSharedRepositoryConnection();
        self::restoreSharedPermissionProvider();
    }

    /** What a theme holds is printed as text: no console styles, no control characters. */
    public function testTheThemesOwnTextIsPrintedAsText(): void
    {
        $theme = $this->theme(['templates/index.twig' => "{% include '<info>a</info>\e[31m' %}"]);

        [, $output] = $this->checkTheme($theme);

        self::assertStringContainsString('"<info>a</info> [31m" does not exist', $output);
    }

    public function testAnUnknownNameExitsOne(): void
    {
        foreach (['no-such-theme', '../themes', ''] as $name) {
            [$exit, $output] = $this->checkTheme($name);
            self::assertSame(1, $exit);
            self::assertStringContainsString('There is no theme', $output);
        }
    }

    /** @return array{int, string} */
    private function checkTheme(string $name): array
    {
        $tester = new CommandTester($this->container()->get(ThemeCheckCommand::class));
        $exit = $tester->execute(['name' => $name]);
        return [$exit, $tester->getDisplay()];
    }
}
