<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Themes;

use PHPUnit\Framework\Attributes\DataProvider;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Render\RenderThemeValidator;
use Thallo\Render\Themes\Check\CheckTime;
use Thallo\Render\Themes\Check\ThemeCheck;
use Thallo\Render\Themes\Check\ThemeCheckResult;
use Thallo\Render\Themes\Check\ThemeProblem;
use Thallo\Render\Themes\Check\ThemeScripts;

/** Everything wrong with a theme folder, found with the code the site runs. */
final class ThemeCheckTest extends AppTestCase
{
    use ThemeFolders;

    protected function tearDown(): void
    {
        $this->removeThemes();
        parent::tearDown();
    }

    public function testTheShippedDefaultThemePasses(): void
    {
        $result = $this->container()->get(ThemeCheck::class)
            ->check(dirname(__DIR__, 3) . '/packages/thallo-render/themes/default');

        self::assertSame([], self::lines($result->problems));
        self::assertSame([], self::lines($result->warnings));
        self::assertTrue($result->passes());
        self::assertSame(
            ['templates/blocks/html.twig', 'templates/blocks/shortcode.twig'],
            $result->diskOnly,
        );
        self::assertGreaterThan(80, $result->counts['templates']);
        self::assertSame(5, $result->counts['stylesheets']);
        self::assertGreaterThan(0, $result->counts['fonts']);
        self::assertSame([], $result->scripts);
    }

    public function testAThemeWithNothingWrongPasses(): void
    {
        $result = $this->check($this->theme(['templates/index.twig' => '<p>{{ site_name }}</p>']));

        self::assertSame([], self::lines($result->problems));
        self::assertSame([], $result->notices);
        self::assertSame(['templates' => 1, 'stylesheets' => 1, 'fonts' => 0], $result->counts);
    }

    public function testAnUnknownSettingIsAProblemInThemeJson(): void
    {
        $theme = $this->theme(json: ['settings' => ['sidebar' => true]]);

        self::assertSame(
            ["theme.json:1 Theme \"{$theme}\": unknown setting `settings.sidebar`."],
            self::lines($this->check($theme)->problems),
        );
    }

    /** Only a review has a limit: a hostile theme may take minutes, and a page waits for the answer. */
    public function testACheckThatRunsOutOfTimeHasThatOneProblem(): void
    {
        $theme = $this->theme(
            ['templates/index.twig' => "{% include 'gone.twig' %}"],
            ['settings' => ['sidebar' => true]],
        );
        $check = $this->container()->get(ThemeCheck::class);

        $result = $check->check($this->themeDir($theme), time: new CheckTime(0.0));
        self::assertFalse($result->passes());
        self::assertSame($result->problems, $result->stops);
        self::assertSame(['theme:1 takes too long to check. Make it smaller, or split what is in it.'], self::lines(
            $result->problems,
        ));
        self::assertEquals(
            $check->check($this->themeDir($theme)),
            $check->check($this->themeDir($theme), time: new CheckTime(60.0)),
            'with time left it is the same check',
        );
    }

    /** One file cannot be stopped half way, so a file that would take all the time is not begun. */
    public function testStylesheetsAndPicturesTooLargeToReadInTimeAreNotRead(): void
    {
        $check = $this->container()->get(ThemeCheck::class);
        $styles = $this->theme(['assets/site.css' => str_repeat(' ', CheckTime::MOST_STYLES + 1)]);
        self::assertTrue($check->check($this->themeDir($styles))->passes());
        self::assertFalse($check->check($this->themeDir($styles), time: new CheckTime(60.0))->passes());

        $picture = $this->theme(['assets/a.svg' => str_repeat(' ', CheckTime::LARGEST_FILE + 1)]);
        self::assertSame([], $check->check($this->themeDir($picture))->scripts);
        $result = $check->check($this->themeDir($picture), time: new CheckTime(60.0));
        self::assertTrue($result->passes());
        self::assertSame(
            [['file' => 'assets/a.svg', 'line' => 1, 'what' => 'could not be read to its end; treat it as holding '
                . 'scripts']],
            $result->scripts,
        );
    }

    /** Its templates have names too, and are read before theme.json is. */
    public function testTheMessagesNameTheThemeAsItIsAskedFor(): void
    {
        $theme = $this->theme(['templates/index.twig' => 'x'], ['settings' => ['sidebar' => true]]);
        $check = $this->container()->get(ThemeCheck::class);

        self::assertSame(
            ["theme.json:1 Theme \"{$theme}\": unknown setting `settings.sidebar`."],
            self::lines($check->check($this->themeDir($theme))->problems),
        );
        self::assertSame(
            ['theme.json:1 Theme "aurora": unknown setting `settings.sidebar`.'],
            self::lines($check->check($this->themeDir($theme), 'aurora')->problems),
        );
    }

    /** @return iterable<string, array{string, string}> */
    public static function unreadableManifests(): iterable
    {
        yield 'not JSON' => ['{nope', 'is not valid JSON'];
        yield 'a word' => ['"aurora"', 'must be a JSON object.'];
        yield 'nothing' => ['', 'is not valid JSON'];
        yield 'an empty object' => ['{}', '`name` must be a non-empty string.'];
        yield 'a list' => ['[1]', 'must be a JSON object.'];
        yield 'odd values' => [
            '{"name":[],"vocabulary":["x"],"stylesheets":[[],"../x.css","\u0000"],"settings":7}',
            '`name` must be a non-empty string.',
        ];
    }

    #[DataProvider('unreadableManifests')]
    public function testAnUnusableThemeJsonIsAProblem(string $json, string $message): void
    {
        $theme = $this->theme();
        $this->put($theme, 'theme.json', $json);

        $problems = $this->check($theme)->problems;

        self::assertSame('theme.json', $problems[0]->file);
        self::assertStringContainsString($message, $problems[0]->message);
    }

    public function testAFolderWithNoThemeInItSaysWhatIsMissing(): void
    {
        $theme = $this->theme();
        exec('rm -rf ' . escapeshellarg($this->themeDir($theme)) . '/*');

        self::assertSame(
            ['templates:1 is missing.', 'theme.json:1 is missing.'],
            self::lines($this->check($theme)->problems),
        );
    }

    public function testFilesThatCannotBeReadAreProblems(): void
    {
        $theme = $this->theme(['templates/index.twig' => 'x', 'templates/sub/a.twig' => 'x']);
        $paths = ['assets/site.css', 'templates/index.twig', 'templates/sub'];
        foreach ($paths as $path) {
            chmod($this->themeDir($theme) . '/' . $path, 0);
        }
        if (is_readable($this->themeDir($theme) . '/assets/site.css')) {
            self::markTestSkipped('This user can read everything.');
        }
        try {
            $result = $this->check($theme);
            $lines = self::lines($result->problems);
            chmod($this->themeDir($theme) . '/theme.json', 0);
            $manifest = self::lines($this->check($theme)->problems);
        } finally {
            chmod($this->themeDir($theme) . '/templates/sub', 0755);
        }

        self::assertSame(array_map(static fn (string $p): string => "{$p}:1 cannot be read.", $paths), $lines);
        self::assertContains('theme.json:1 cannot be read.', $manifest);
        self::assertSame([], $result->stops);
        self::assertSame(['assets/site.css:1 cannot be read.'], self::lines($result->unread));
        self::assertSame(array_slice($lines, 1), self::lines($result->templateProblems()));
    }

    /** @return iterable<string, array{string, int}> a folder, and what its owner may do with it */
    public static function closedFolders(): iterable
    {
        foreach (['templates', 'templates/sub', 'templates/sub/deep'] as $folder) {
            yield "{$folder}, closed" => [$folder, 0];
            yield "{$folder}, names only" => [$folder, 0444];
            yield "{$folder}, not its names" => [$folder, 0111];
        }
    }

    /** The site draws the default theme's templates in place of what it cannot open, and says nothing. */
    #[DataProvider('closedFolders')]
    public function testAFolderThatCannotBeOpenedIsReportedAndKeepsItsCard(string $folder, int $mode): void
    {
        $theme = $this->theme(['templates/index.twig' => 'x', 'templates/sub/deep/a.twig' => 'x']);
        chmod($this->themeDir($theme) . '/' . $folder, $mode);
        if (is_readable($this->themeDir($theme) . '/' . $folder) && $mode === 0) {
            self::markTestSkipped('This user can read everything.');
        }
        try {
            $result = $this->check($theme);
            $offered = (new RenderThemeValidator(dirname($this->themeDir($theme))))->isValidTheme($theme);
        } finally {
            chmod($this->themeDir($theme) . '/' . $folder, 0755);
        }

        self::assertSame(["{$folder}:1 cannot be read."], self::lines($result->problems));
        self::assertSame([], $result->stops);
        self::assertTrue($offered);
    }

    public function testAnAssetsFolderThatCannotBeOpenedMayHoldScripts(): void
    {
        $theme = $this->theme(['assets/js/menu.js' => '']);
        chmod($this->themeDir($theme) . '/assets/js', 0);
        if (is_readable($this->themeDir($theme) . '/assets/js')) {
            self::markTestSkipped('This user can read everything.');
        }
        try {
            $result = $this->check($theme);
        } finally {
            chmod($this->themeDir($theme) . '/assets/js', 0755);
        }

        self::assertTrue($result->passes());
        self::assertSame([[
            'file' => 'assets/js',
            'line' => 1,
            'what' => 'could not be read to its end; treat it as holding scripts',
        ]], $result->scripts);
    }

    /** An upload refuses links. On the server one works, and what it names is checked like the rest. */
    public function testALinkedTemplateIsCheckedAndMentioned(): void
    {
        $theme = $this->theme(['shared/card.twig' => "x\n{{ a|shuffle }}", 'shared/more/b.twig' => 'x']);
        $dir = $this->themeDir($theme);
        symlink($dir . '/shared/card.twig', $dir . '/templates/card.twig');
        symlink($dir . '/shared/more', $dir . '/templates/more');

        $result = $this->check($theme);

        self::assertSame(
            ['templates/card.twig:2 Filter "shuffle" is not allowed.'],
            self::lines($result->problems),
        );
        self::assertSame([
            'templates/card.twig:1 is a link. It works here, and an upload refuses links.',
            'templates/more:1 is a link to a folder. It works here, its templates are not checked, '
                . 'and an upload refuses links.',
        ], self::lines($result->notices));
        self::assertSame([], $result->stops);
        self::assertTrue((new RenderThemeValidator(dirname($dir)))->isValidTheme($theme));
    }

    public function testImportantOnAManagedPropertyNamesStylesheetAndLine(): void
    {
        $theme = $this->theme([
            'assets/css/site.css' => "/* two\nlines */\n.site { color: red; }\n\n"
                . ".thallo-block-hero {\n  z-index: 1;\n  padding: 0 !important;\n}\n@import 'x.css';\n",
        ], ['stylesheets' => ['assets/css/site.css']]);

        $lines = self::lines($this->check($theme)->problems);

        self::assertCount(2, $lines);
        self::assertStringStartsWith(
            'assets/css/site.css:7 !important on managed property padding',
            $lines[0],
        );
        self::assertStringStartsWith('assets/css/site.css:9 @import cannot be delivered', $lines[1]);
    }

    /** A mention does no harm, unless the stylesheet before it runs on into this one. */
    public function testAStylesheetThatOnlyMentionsAForbiddenRuleIsAccepted(): void
    {
        $mentions = "/* no @import here */\n.card:not(.thallo-block) { color: red !important }\n";
        $theme = $this->theme(
            ['assets/a.css' => '.a { color: red }', 'assets/b.css' => $mentions],
            ['stylesheets' => ['assets/a.css', 'assets/b.css']],
        );

        self::assertSame([], self::lines($this->check($theme)->problems));
        self::assertTrue((new RenderThemeValidator(dirname($this->themeDir($theme))))->isValidTheme($theme));

        $this->put($theme, 'assets/a.css', '.a { color: red } .thallo-block {');
        $lines = self::lines($this->check($theme)->problems);
        self::assertCount(2, $lines);
        self::assertStringStartsWith('assets/b.css:1 @import cannot be delivered', $lines[0]);
        self::assertStringStartsWith('assets/b.css:2 !important on managed property color', $lines[1]);
    }

    /** What the site's own rules miss is only told: it changes neither the problems nor the answer. */
    public function testAnImportantTheSiteMissesIsAWarning(): void
    {
        $theme = $this->theme();
        $this->put($theme, 'assets/site.css', ".a{}\n.thallo-block{color:red ! important;&:hover{z-index:1}}");
        $this->put($theme, 'assets/unlisted.css', '.thallo-block{color:red ! important}');

        $result = $this->check($theme);

        self::assertSame([], self::lines($result->problems));
        self::assertSame([], $result->notices);
        self::assertSame(
            ['assets/site.css:2 !important on managed property color in a block rule (.thallo-block) '
                . 'would defeat managed settings'],
            self::lines($result->warnings),
        );
        self::assertTrue($result->passes());
        self::assertFalse($result->toArray()['warnings'][0]['refuses']);
    }

    /** The site joins the stylesheets and serves them from the top of the assets address. */
    public function testARelativeLinkThatOnlyWorksBesideItsStylesheetIsAWarning(): void
    {
        $theme = $this->theme([
            'assets/img/a b.jpg' => 'x',
            'assets/css/b.png' => 'x',
            'assets/css/both.png' => 'x',
            'assets/both.png' => 'x',
            'assets/css/site.css' => <<<'CSS'
                .a { background: url(../img/a\ b.jpg) }
                .b { background: URL( "../img/a%20b.jpg?v=1#x" ), url('b.png'); color: red }
                .c { background: url(b.png), url(b.png) }
                /* url(b.png) */ .d::after { content: "url(b.png)" }
                .e { background: url(both.png), url(img/a%20b.jpg), url(../img/gone.jpg), url(#x), url() }
                .f { background: url(/b.png), url(//b.png), url(data:b.png), url(https://x.test/b.png), url(?b.png) }
                .g { background: url(../../theme.json), url(../../../../themes/x), url(b.png\0), url(../css) }
                CSS,
            'assets/top.css' => '.a { background: url(css/b.png), url(b.png) }',
        ], ['stylesheets' => ['assets/css/site.css', 'assets/top.css']]);

        $result = $this->check($theme);

        $says = static fn (string $at, string $link, string $works): string => "assets/css/site.css:{$at} "
            . "url({$link}) asks for a file that is not there: the site serves every stylesheet from the top of "
            . "assets/, not from its own folder. {$works}";
        self::assertSame([
            $says('1', '../img/a b.jpg', 'Write url("img/a%20b.jpg").'),
            $says('2', '../img/a%20b.jpg?v=1#x', 'Write url("img/a%20b.jpg?v=1#x").'),
            $says('2', 'b.png', 'Write url("css/b.png").'),
            $says('3', 'b.png', 'Write url("css/b.png").'),
            $says('7', '../../theme.json', 'Put the file in assets/ and link it from there.'),
        ], self::lines($result->warnings));
        self::assertSame([], self::lines($result->problems));
        self::assertTrue($result->passes());
    }

    /** What it says to write is CSS that a browser reads as the same address. */
    public function testTheAddressToWriteIsValidCssWhateverFollowsTheFile(): void
    {
        $theme = $this->theme([
            'assets/css/a.png' => 'x',
            'assets/css/site.css' => <<<'CSS'
                .a { background: url('a.png?x="y"') }
                .a { background: url("a.png?x=\\y") }
                .a { background: url("a.png?x=\a y#\"z") }
                .a { background: url(a.png?x=\'y\)) }
                CSS,
        ], ['stylesheets' => ['assets/css/site.css']]);

        $write = array_map(
            static fn (string $line): string => substr($line, (int) strpos($line, 'Write ')),
            self::lines($this->check($theme)->warnings),
        );

        self::assertSame([
            'Write url("css/a.png?x=%22y%22").',
            'Write url("css/a.png?x=\\\\y").',
            'Write url("css/a.png?x=y#%22z").',
            "Write url(\"css/a.png?x='y)\").",
        ], $write);
    }

    public function testALongListOfSuchLinksIsCut(): void
    {
        $theme = $this->theme(
            ['assets/css/a.png' => 'x', 'assets/css/a.css' => str_repeat(".a{background:url(a.png)}\n", 60)],
            ['stylesheets' => ['assets/css/a.css']],
        );

        $lines = self::lines($this->check($theme)->warnings);

        self::assertCount(51, $lines);
        self::assertSame('assets/css/a.css:51 more like these from here on', $lines[50]);
    }

    public function testALinterViolationNamesTemplateAndLine(): void
    {
        $theme = $this->theme(['templates/blocks/promo.twig' => "<p>\n{{ names|shuffle }}\n</p>"]);

        self::assertSame(
            ['templates/blocks/promo.twig:2 Filter "shuffle" is not allowed.'],
            self::lines($this->check($theme)->problems),
        );
    }

    public function testATemplateTooLargeOrTooDeepIsAProblemAndKeepsItsCard(): void
    {
        $theme = $this->theme([
            'templates/deep.twig' => str_repeat('{% if a %}', 600) . str_repeat('{% endif %}', 600),
            'templates/large.twig' => str_repeat('{{ a }}', 300_000),
            'templates/other.twig' => "{{ constant('X') }}{% include 'deep.twig' %}",
        ]);

        $result = $this->check($theme);

        self::assertSame([
            'templates/deep.twig:1 The template has more than 500 tags inside each other.',
            'templates/large.twig:1 The template has 2,051 KB, and may have at most 512 KB.',
        ], array_slice(self::lines($result->problems), 0, 2));
        self::assertCount(3, $result->problems);
        self::assertStringStartsWith('templates/other.twig:1 ', self::lines($result->problems)[2]);
        self::assertTrue((new RenderThemeValidator(dirname($this->themeDir($theme))))->isValidTheme($theme));
    }

    public function testAnOrdinaryTemplateOfFourHundredKilobytesPasses(): void
    {
        $row = "{% if a.b %}<li class=\"row\"><a href=\"{{ a.url }}\">{{ a.title|upper }}</a></li>{% endif %}\n"
            . str_repeat('<p>Some words that say something.</p>', 5) . "\n";

        $result = $this->check($this->theme([
            'templates/large.twig' => str_repeat($row, (int) ceil(400 * 1024 / strlen($row))),
        ]));

        self::assertSame([], self::lines($result->problems));
    }

    public function testTooMuchInAllTemplatesTogetherIsOneProblem(): void
    {
        $theme = $this->theme(['templates/broken.twig' => '{% if %}']);
        for ($i = 0; $i < 11; $i++) {
            $this->put($theme, "templates/p{$i}.twig", str_repeat('x', 500 * 1024));
        }

        self::assertSame(
            ['templates:1 The theme has 5.4 MB of templates, and may have at most 5 MB.'],
            self::lines($this->check($theme)->problems),
        );
        self::assertTrue((new RenderThemeValidator(dirname($this->themeDir($theme))))->isValidTheme($theme));
    }

    public function testAMissingPartialIsReported(): void
    {
        $theme = $this->theme(['templates/index.twig' => "\n{% include 'partials/nope.twig' %}"]);

        self::assertSame(
            ['templates/index.twig:2 include target "partials/nope.twig" does not exist.'],
            self::lines($this->check($theme)->problems),
        );
    }

    public function testATargetThatIsNotConstantIsReportedOnce(): void
    {
        $theme = $this->theme(['templates/index.twig' => '{% include name %}']);

        self::assertSame(
            ['templates/index.twig:1 include target must be a constant string.'],
            self::lines($this->check($theme)->problems),
        );
    }

    /** The default theme's entry.twig extends layout.twig, which this theme replaces. */
    public function testAProblemInAFileTheThemeBreaksSaysWhoseFileItIs(): void
    {
        $theme = $this->theme(['templates/layout.twig' => "{% extends 'entry.twig' %}"]);

        $lines = self::lines($this->check($theme)->problems);

        self::assertStringStartsWith('templates/entry.twig:', $lines[0]);
        self::assertStringContainsString('never ends: ', $lines[0]);
        self::assertStringEndsWith('(the default theme\'s file)', $lines[0]);
    }

    public function testATemplateThatDrawsItselfAgainIsANotice(): void
    {
        $theme = $this->theme(['templates/_tree.twig' => "{% if deep %}{% include '_tree.twig' %}{% endif %}"]);

        $result = $this->check($theme);

        self::assertTrue($result->passes());
        self::assertCount(1, $result->notices);
        self::assertSame('templates/_tree.twig', $result->notices[0]->file);
    }

    public function testEveryProblemIsListedNotOnlyTheFirst(): void
    {
        $theme = $this->theme(
            [
                'assets/a.css' => "@import 'x.css';\n@charset 'utf-8';",
                'templates/index.twig' => "{{ a|raw }}\n{{ b|raw }}\n{% include 'nope.twig' %}",
                'templates/list.twig' => '{% if %}',
            ],
            ['settings' => ['nope' => 1], 'vocabulary' => [], 'stylesheets' => ['assets/a.css']],
        );

        $result = $this->check($theme);
        $places = array_map(static fn (ThemeProblem $p): string => "{$p->file}:{$p->line}", $result->problems);

        self::assertFalse($result->passes());
        self::assertSame([
            'theme.json:1', 'theme.json:1',
            'assets/a.css:1', 'assets/a.css:2',
            'templates/index.twig:1', 'templates/index.twig:2', 'templates/index.twig:3',
            'templates/list.twig:1',
        ], $places);
        self::assertCount(8, $result->toArray()['problems']);
        self::assertSame(array_slice($result->problems, 0, 4), $result->stops);
        self::assertSame([], $result->stopsWithPageCache);
        self::assertSame(array_slice($result->problems, 4), $result->templateProblems());
        self::assertCount(4, $result->toArray()['stops']);
    }

    public function testScriptsAreListed(): void
    {
        $theme = $this->theme([
            'assets/menu.js' => '',
            'assets/lib/x.MJS' => '',
            'templates/index.twig' => implode("\n", [
                '<script>if (a<b) { b.onclick = 1 }</script>',
                '<button {% if x %}class="a > b"{% endif %}',
                "  onclick='go()'>Go</button>",
                '<a href=" java&#115;cript:go()">x</a>',
                "{% set link = 'javascript:go()' %}",
                '{% verbatim %}<script>{{ x }}</script>{% endverbatim %}',
                '<{{ tag }}{{ attrs }} onload="x">',
                '<script src="{{ runtime_script() }}.js"></script>',
            ]),
        ]);

        self::assertSame([
            'assets/lib/x.MJS:1 script file',
            'assets/menu.js:1 script file',
            'templates/index.twig:1 <script> tag',
            'templates/index.twig:3 onclick handler',
            'templates/index.twig:4 javascript: link',
            'templates/index.twig:5 javascript: link',
            'templates/index.twig:6 <script> tag',
            'templates/index.twig:7 onload handler',
            'templates/index.twig:8 <script> tag',
        ], $this->scripts($theme));
    }

    public function testTheRuntimeScriptIsNotListed(): void
    {
        $theme = $this->theme([
            'templates/layout.twig' => "<script defer src=\"{{ runtime_script() }}\"></script>\n"
                . "<script src='{{- runtime_script( ) -}}'></script>\n{{ color_mode_script() }}",
        ]);

        self::assertSame([], $this->scripts($theme));
    }

    /** A browser takes the first src, and an SVG script runs its href. */
    public function testAScriptThatOnlyMentionsTheRuntimeScriptIsListed(): void
    {
        $theme = $this->theme([
            'assets/a.svg' => "<svg><script src='\x01'/></svg>",
            'templates/index.twig' => implode("\n", [
                '<script src="x.js" src="{{ runtime_script() }}"></script>',
                '<script src src="{{ runtime_script() }}"></script>',
                '<script {% if a %}src="{{ runtime_script() }}"{% else %}src="x.js"{% endif %}></script>',
                '<svg><script href="x.js" src="{{ runtime_script() }}"></script></svg>',
                '<svg><script src="{{ runtime_script() }}" xlink:href="x.js"></script></svg>',
            ]),
        ]);

        self::assertSame([
            'assets/a.svg:1 <script> tag',
            ...array_map(static fn (int $line): string => "templates/index.twig:{$line} <script> tag", range(1, 5)),
        ], $this->scripts($theme));
    }

    public function testAFrameWrittenInPlaceThatHoldsAScriptIsListed(): void
    {
        $theme = $this->theme([
            'templates/index.twig' => implode("\n", [
                '<iframe srcdoc="<p>plain</p>"></iframe>',
                '<iframe srcdoc="&lt;script&gt;x&lt;/script&gt;"></iframe>',
                "<iframe srcdoc='<b onclick=\"x()\">'></iframe>",
                '<iframe srcdoc="<script src=\'&#1;\'></script>"></iframe>',
            ]),
        ]);

        self::assertSame([
            'templates/index.twig:2 srcdoc with a script',
            'templates/index.twig:3 srcdoc with a script',
            'templates/index.twig:4 srcdoc with a script',
        ], $this->scripts($theme));
    }

    public function testWhatOnlyLooksLikeAScriptIsNotListed(): void
    {
        $theme = $this->theme([
            'templates/index.twig' => implode("\n", [
                '{# <script> onclick="x" #}',
                '<!-- <script>x</script> -->',
                '<p title="onclick=go() <script>" data-on="1">turn on="now", onclick=x</p>',
                '{{ "<b onclick=x>" }}{% set on = { onclick: "a}}b", c: { d: 1 }} %}',
                "<a{{ style_element('root', 'a', also=['onload=b']) }} href=\"/javascript:x\" once=\"1\">x</a>",
                '<style>a { content: "<b onclick=x>" }</style>',
            ]),
        ]);

        self::assertSame([], $this->scripts($theme));
    }

    public function testAnSvgWithAScriptIsListed(): void
    {
        $theme = $this->theme([
            'assets/a.svg' => "<svg xmlns='http://www.w3.org/2000/svg'>\n<script>alert(1)</script></svg>",
            'assets/b.svg' => '<svg onload="alert(1)"><a xlink:href="javascript:x"/></svg>',
            'assets/c.svg' => '<svg><path d="M0 0"/></svg>',
        ]);

        self::assertSame([
            'assets/a.svg:2 <script> tag',
            'assets/b.svg:1 javascript: link',
            'assets/b.svg:1 onload handler',
        ], $this->scripts($theme));
    }

    /** Nobody has vetted an uploaded theme: what never closes must not cost more than one pass. */
    public function testTagsThatNeverCloseAreReadInOnePass(): void
    {
        $dir = sys_get_temp_dir() . '/thallo-scripts-' . bin2hex(random_bytes(4));
        mkdir($dir);
        $files = [];
        $opened = ['<script ', '<script>', '{{a ', '{#', "{{'", '<a b="', '<!--', '<style>', '<a/srcdoc='];
        foreach ($opened as $i => $open) {
            file_put_contents("{$dir}/{$i}.twig", str_repeat($open, 200_000) . "\n<b onclick=x>");
            $files[] = "{$i}.twig";
        }
        $start = hrtime(true);
        try {
            ThemeScripts::in($dir, $files);
        } finally {
            exec('rm -rf ' . escapeshellarg($dir));
        }

        self::assertLessThan(5.0, (hrtime(true) - $start) / 1e9);
    }

    private function check(string $theme): ThemeCheckResult
    {
        return $this->container()->get(ThemeCheck::class)->check($this->themeDir($theme));
    }

    /** @return list<string> */
    private function scripts(string $theme): array
    {
        return array_map(
            static fn (array $s): string => "{$s['file']}:{$s['line']} {$s['what']}",
            $this->check($theme)->scripts,
        );
    }

    /**
     * @param list<ThemeProblem> $problems
     * @return list<string>
     */
    private static function lines(array $problems): array
    {
        return array_map(static fn (ThemeProblem $p): string => "{$p->file}:{$p->line} {$p->message}", $problems);
    }
}
