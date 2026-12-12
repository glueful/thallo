<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use Thallo\Render\Style\ThemeCssLint;

/**
 * The lint decides whether a live theme keeps its site, so what it says of an ordinary stylesheet is
 * fixed here case by case, odd ones included. Provision and the Appearance page read every theme
 * with it, so a stylesheet of any size or shape must cost little.
 */
final class ThemeCssLintTest extends TestCase
{
    private const BAD = '.thallo-block-hero{padding:1px !important}';

    /** @return iterable<string, array{string, list<string>}> a stylesheet => line:property or line:@rule */
    public static function stylesheets(): iterable
    {
        yield 'empty' => ['', []];
        yield 'a block rule' => [self::BAD, ['1:padding']];
        yield 'no rule at all' => ['.thallo-block !important', []];
        yield 'a rule of the theme\'s own' => ['.site{padding:1px !important}', []];
        yield 'an unmanaged property' => ['.thallo-block{z-index:1 !important;--color:red !important}', []];
        yield 'capitals' => ['.thallo-block{PADDING:1px !IMPORTANT}', ['1:padding']];
        yield 'capitals in the class' => ['.Thallo-Block{padding:1px !important}', []];
        yield 'each declaration on its own line' => [
            ".thallo-block{\n  color:red;\n  width:1px !important;\n\n  margin : 0 !important\n}",
            ['3:width', '5:margin'],
        ];
        yield 'CRLF' => ["a{}\r\n.thallo-block{\r\n\tcolor:red !important;\r\n}\r\n", ['3:color']];
        yield 'a BOM' => ["\xEF\xBB\xBF" . self::BAD, ['1:padding']];
        yield 'nested at-rules' => [
            "@layer x{@supports (display:grid){\n@media print{@container (width>1px){" . self::BAD . '}}}}',
            ['2:padding'],
        ];
        yield 'after font-face and keyframes' => [
            "@font-face{font-family:x;src:url(data:font/woff2;base64,AA==)}\n"
                . "@keyframes k{from{color:red !important}to{color:blue}}\n" . self::BAD,
            ['3:padding'],
        ];
        yield 'a comment keeps its lines' => ["/* a\n{ } ; !important\n*/" . self::BAD, ['3:padding']];
        yield 'comments inside a rule' => [
            ".thallo-/*x*/block/*{*/{/*}*/pad/**/ding/*;*/:1px !/**/important/*;*/}",
            ['1:padding'],
        ];
        yield 'a comment that never ends is read on' => ['a{}/* ' . self::BAD, ['1:padding']];
        yield 'a slash does not close the star that opened' => ['/*/' . self::BAD . '/**/', []];
        yield 'a commented rule' => ['/*' . self::BAD . '*/', []];
        yield 'a semicolon in a data URL' => [
            '.thallo-block{background:url("data:image/png;base64,AA==") !important}',
            [],
        ];
        yield '!important in a string' => ['.thallo-block{color:var(--x,"!important")}', ['1:color']];
        yield 'braces in a string' => ['.thallo-block:after{content:"}";color:red !important}', []];
        yield 'an escaped name' => ['.thallo-block{p\\61 dding:1px !important}', []];
        yield 'a declaration before a nested rule' => [
            '.thallo-block{color:red !important;&:hover{width:1px !important}}',
            [],
        ];
        yield 'a block that never ends' => ['.thallo-block{padding:1px !important', []];
        yield 'a stray closing brace' => ['}}' . self::BAD . '}', ['1:padding']];
        yield 'a block with no selector' => ['.thallo-block{{padding:1px !important}}', []];
        yield 'a space before important' => ['.thallo-block{padding:1px ! important}', []];
        yield 'constructs a layer cannot hold, in line order' => [
            "@namespace x;\n" . self::BAD . "\n@IMPORT 'a';@charset \"b\";",
            ['1:@namespace', '2:padding', '3:@import', '3:@charset'],
        ];
    }

    /** @param list<string> $expected */
    #[DataProvider('stylesheets')]
    public function testWhatItSaysOfAnOrdinaryStylesheet(string $css, array $expected): void
    {
        self::assertSame($expected, array_map(static function (array $problem): string {
            preg_match('/\A@\w+|managed property (\S+)/', $problem['message'], $m);
            return $problem['line'] . ':' . ($m[1] ?? $m[0]);
        }, ThemeCssLint::problems($css)));
    }

    /** @return iterable<string, array{string}> a part of a stylesheet that only mentions a forbidden rule */
    public static function mentions(): iterable
    {
        foreach (['@import', '@charset', '@namespace', '@IMPORT'] as $rule) {
            yield "{$rule} in a comment" => ["/* no {$rule} 'x.css'; here */"];
            yield "{$rule} in a comment of several lines" => ["/*\n * \"\n * {$rule} url(x);\r\n */"];
            yield "{$rule} in a comment in a rule" => [".a{color/* {$rule} */:red;/*{$rule}*/}"];
            yield "{$rule} in double quotes" => [".a::after{content:\"it's {$rule} /x\"}"];
            yield "{$rule} in single quotes" => [".a::after{content:'say \"{$rule}\"'}"];
            yield "{$rule} after an escaped quote" => [".a::after{content:\"\\\" {$rule} \\\\\"}"];
            yield "{$rule} after an escaped line break"
                => [".a::after{content:\"a\\\n{$rule} b\\\r\n{$rule}\"}"];
            yield "{$rule} in a quoted address" => [".a{background:url( \"data:image/svg+xml,{$rule};\" )}"];
            yield "{$rule} in an at-rule's string" => ["@supports (content:\"{$rule}\"){.a{color:red}}"];
        }
    }

    /** With a real one straight after it, or before it, which is still refused, and alone. */
    #[DataProvider('mentions')]
    public function testARuleThatIsOnlyMentionedIsAcceptedAndARealOneAfterItIsNot(string $css): void
    {
        self::assertSame([], ThemeCssLint::problems($css));
        self::assertSame([], ThemeCssLint::problems("\xEF\xBB\xBF.b{color:red}\r\n{$css}\n/**/.c{}\n"));
        $breaks = substr_count($css, "\n");
        foreach (['@import', '@charset', '@namespace'] as $rule) {
            $after = ["{$css}{$rule} 'x';.b{}", "{$css}\n@media print{{$rule} 'x';}", ".b{{$rule} 'x'}{$css}"];
            foreach ($after as $i => $real) {
                $found = ThemeCssLint::problems($real);
                self::assertCount(1, $found, $real);
                self::assertStringStartsWith("{$rule} cannot be delivered", $found[0]['message']);
                self::assertSame([$breaks + 1, $breaks + 2, 1][$i], $found[0]['line']);
            }
        }
    }

    public function testARealRuleAfterAnyNumberOfMentionsIsStillFound(): void
    {
        $many = 5 * ThemeCssLint::MAX_PROBLEMS;
        $found = ThemeCssLint::problems(str_repeat("/* @import */\n", $many) . "@import 'x';a{}");

        self::assertCount(1, $found);
        self::assertSame($many + 1, $found[0]['line']);
    }

    /** @return iterable<string, array{string}> what cannot be accounted for keeps its refusal */
    public static function doubtfulMentions(): iterable
    {
        yield 'a comment that never ends' => ['a{}/* @import'];
        yield 'a comment that only seems to end' => ['a{}/*/ @import'];
        yield 'a string that never ends' => ['a{content:"@import'];
        yield 'a string that a line break ends' => ["a{content:\"@import\n\"}"];
        yield 'a string that a form feed ends' => ["a{content:\"@import\f\"}"];
        yield 'after a string that a line break ends' => ["a{content:\"\n@import '\";color:red}/**/"];
        yield 'an address with no quotes' => ['a{background:url(@import)}'];
        yield 'after a quote in an address' => ['a{background:url(x");b:url(x"@import)}'];
        yield 'after a comment mark in an address' => ['a{background:url(/*)}@import "x";b{c:url(*/)}'];
        yield 'an escaped sign' => ['a{}\\@import{}'];
        yield 'after a comment that ended early' => ['/* /* */ @import */a{}'];
        yield 'HTML comment marks' => ['<!-- @import --> a{}'];
        yield 'after HTML comment marks' => ['<!-- a{} --> /* @import */ a{}'];
        yield 'a brace that ends the layer' => ['}/* @import */a{}'];
        yield 'a brace that ends the layer later' => ['/* @import */a{}}'];
        yield 'a block that never ends' => ['/* @import */a{color:red'];
        yield 'a selector that never opens' => ['/* @import */a{}.thallo-block'];
        yield 'a bracket that never ends' => ['/* @import */a:not({color:red}'];
        yield 'a bracket closed by a brace' => ['/* @import */a{color:(red}a)}'];
        yield 'NUL' => ["a{color:\0}/* @import */a{}"];
        yield 'not UTF-8' => ["/* \xFF @import */a{}"];
    }

    #[DataProvider('doubtfulMentions')]
    public function testAMentionThatCannotBeAccountedForIsStillRefused(string $css): void
    {
        self::assertNotSame([], ThemeCssLint::problems($css));
    }

    /** @return iterable<string, array{string}> */
    public static function harmlessSelectors(): iterable
    {
        yield 'one that leaves blocks out' => ['.card:not(.thallo-block)'];
        yield 'one that resembles a block' => ['.thallo-blockade'];
        yield 'one that resembles a block, left out' => ['.card:not(.thallo-blockade)'];
        yield 'several things left out' => ['.card:not(.wide, .thallo-block ,a.b > c)::before'];
        yield 'a list' => [".a ,\n.b > h2.card:not( .thallo-block ):hover,.thallo-blockade1#x"];
        yield 'left out further up' => ['section:not(.thallo-block) > .card'];
    }

    #[DataProvider('harmlessSelectors')]
    public function testASelectorThatDoesNotSelectABlockIsAccepted(string $selector): void
    {
        $rule = $selector . '{padding:0 !important;color:red !important}';
        self::assertSame([], ThemeCssLint::problems($rule));
        self::assertSame([], ThemeCssLint::problems("/* x */@media print{@supports (a:b){\n/**/{$rule}\n}}a{}"));
        // One of a block, straight after it, is refused for itself alone.
        $found = ThemeCssLint::problems($rule . "\n" . self::BAD);
        self::assertCount(1, $found);
        self::assertSame(substr_count($rule, "\n") + 2, $found[0]['line']);
        self::assertStringContainsString('(.thallo-block-hero)', $found[0]['message']);
    }

    public function testAMessageQuotesTheSelectorAsItIsWritten(): void
    {
        $found = ThemeCssLint::problems('@layer .thallo-block;.thallo-blockade{color:red !important}');

        self::assertSame([[
            'line' => 1,
            'message' => '!important on managed property color in a block rule '
                . '(@layer .thallo-block;.thallo-blockade) would defeat managed settings',
        ]], $found);
    }

    /** @return iterable<string, array{string}> */
    public static function selectorsOfBlocks(): iterable
    {
        $selectors = [
            '.thallo-block', '.card.thallo-block', '.thallo-block .card', '.card .thallo-block',
            '.thallo-block--x', '.thallo-block_x', '.card,.thallo-block', '.thallo-blockade,.thallo-block-hero',
            '.thallo-blockade.THALLO-BLOCK',
            // It leaves out one kind of block, and not the others.
            '.card:not(.thallo-block-hero)', '.card:not(.thallo-block.wide)', '.card:not(.thallo-block .card)',
            '.card:not(.Thallo-Block):not(.thallo-blockade)',
            // Nothing of the theme's own is named, so it may be a part of a block.
            ':not(.thallo-block)', '*:not(.thallo-block)', 'div:not(.thallo-block)', '.thallo-blockade *',
            '.thallo-blockade p', '.thallo-blockade,p', '.card:not(.thallo-block) div', '#x:not(.thallo-block)',
            '.t-pt-md:not(.thallo-block)', '.thallo-blockade .thallo-picture', '.card .t-pt-md:not(.thallo-block)',
            '.card:not(:not(.thallo-block))', '.card:not(:is(.thallo-block))', '.card:is(.thallo-block)',
            '.card:where(.thallo-block)', '.card:has(.thallo-block)', '.card:has(:not(.thallo-block))',
            '.card:nth-child(1 of .thallo-block)', '.thallo-blockade::slotted(*)',
            '.thallo-blockade[class*="thallo-block"]', '.card[class*=".thallo-block"]', '.thallo-blockade [data-x]',
            '&.thallo-blockade', '.thallo-blockade &', '.card:not(&):not(.thallo-block)',
            '.thallo-blockade .thallo-\\62 lock', '.thallo-block\\61', '.thallo-/**/blockade', '.thallo-blockade/**/.x',
            ".thallo-block\u{E9}", '.thallo-blockade|*', '.thallo-blockade :not(.thallo-block', '.thallo-blockade)',
            '.thallo-blockade;', '.thallo-blockade!', '.thallo-blockade "x"', '.a:not(.thallo-block) .',
            '--x:.thallo-blockade', '@x .thallo-blockade', '@scope (.thallo-blockade)',
        ];
        foreach ($selectors as $selector) {
            yield $selector => [$selector . '{padding:0 !important}'];
        }
        $ours = '.thallo-blockade{padding:0 !important}';
        yield 'in a rule of a block' => [".thallo-block{{$ours}}"];
        yield 'in any other rule' => [".card{{$ours}}"];
        yield 'in an at-rule in a rule' => [".thallo-block{@media print{{$ours}}}"];
        yield 'in a scope' => ["@scope (.thallo-block){{$ours}}"];
        yield 'in an at-rule in a scope' => ["@scope (.thallo-block){@media print{{$ours}}}"];
        yield 'in an at-rule not known' => ["@x{{$ours}}"];
        yield 'in an at-rule a browser drops' => ["@media print){{$ours}}"];
        yield 'after the layer' => ["}{$ours}"];
        yield 'after a comment mark in a string' => [
            '.thallo-blockade{content:"/*"}'
                . '.thallo-block{/**/;color:red !important}',
        ];
        yield 'after a comment mark in an address' => [
            '.thallo-blockade{background:url(/*)}.thallo-block{/**/;color:red !important}',
        ];
        yield 'a selector in a string' => ['.card{content:".thallo-blockade{;color:red !important}"}'];
    }

    #[DataProvider('selectorsOfBlocks')]
    public function testASelectorThatMaySelectABlockIsStillRefused(string $css): void
    {
        self::assertNotSame([], ThemeCssLint::problems($css . 'a{}'));
    }

    public function testNothingIsLiftedAfterAStylesheetThatRunsOn(): void
    {
        $css = '/* @import */.thallo-blockade{padding:0 !important}';

        self::assertSame([], ThemeCssLint::problems($css, static fn (): bool => true));
        self::assertCount(2, ThemeCssLint::problems($css, static fn (): bool => false));
        $asked = static fn (): bool => self::fail('asked where nothing depends on it');
        self::assertSame([], ThemeCssLint::problems('a{}', $asked));
    }

    public function testTheMessagesAreTheOnesASiteLogs(): void
    {
        self::assertSame([
            "a.css:1: @import cannot be delivered inside @layer theme; declare the stylesheet in theme.json instead",
            'a.css:2: !important on managed property padding in a block rule '
                . "(.a, .thallo-block) would defeat managed settings",
        ], ThemeCssLint::lint("@import 'x';a{}.a,\r\n\t .thallo-block { padding: 0 !important }", 'a.css'));
    }

    public function testALongListIsCutAndSaysSo(): void
    {
        $all = ThemeCssLint::problems(str_repeat(self::BAD . "\n", ThemeCssLint::MAX_PROBLEMS));
        self::assertCount(ThemeCssLint::MAX_PROBLEMS, $all);
        self::assertStringContainsString('padding', end($all)['message']);

        // The first in line order are the ones kept, whichever rule found them.
        $css = str_repeat(self::BAD . "\n", ThemeCssLint::MAX_PROBLEMS - 1) . str_repeat("@import 'x';\n", 500);
        $cut = ThemeCssLint::problems($css);
        self::assertCount(ThemeCssLint::MAX_PROBLEMS + 1, $cut);
        self::assertStringContainsString('padding', $cut[0]['message']);
        self::assertStringContainsString('@import', $cut[ThemeCssLint::MAX_PROBLEMS - 1]['message']);
        self::assertStringContainsString('more problems', end($cut)['message']);
        self::assertSame(ThemeCssLint::MAX_PROBLEMS + 1, end($cut)['line']);
    }

    public function testALongSelectorIsCutInTheMessage(): void
    {
        $message = ThemeCssLint::problems('.thallo-block' . str_repeat(',.é', 50_000) . '{width:0 !important}')[0];

        self::assertLessThan(ThemeCssLint::MAX_SELECTOR + 200, strlen($message['message']));
        self::assertStringContainsString('…)', $message['message']);
        self::assertTrue(mb_check_encoding($message['message'], 'UTF-8'));
    }

    /** @return iterable<string, array{string, int}> PHP that makes the stylesheet => problems in it */
    public static function largeStylesheets(): iterable
    {
        $bad = "'" . self::BAD . "'";
        $more = ThemeCssLint::MAX_PROBLEMS + 1;
        yield 'long text, a closing brace, a rule' => ["str_repeat('x', 2_000_000) . '}' . {$bad}", 1];
        yield 'an open block, long text, a rule' => ["'a{' . str_repeat('x', 2_000_000) . '{' . {$bad}", 1];
        yield 'imports' => ["str_repeat('@import ', 250_000)", $more];
        yield 'block rules' => ["str_repeat({$bad}, 50_000)", $more];
        yield 'a long selector with many declarations' => [
            "str_repeat('.thallo-block,', 8_000) . 'a{' . str_repeat('width:0 !important;', 1_000) . '}'",
            $more,
        ];
        yield 'a long comment' => ["'/*' . str_repeat('x', 2_000_000) . '*/' . {$bad}", 1];
        yield 'comments' => ["str_repeat('/**/', 500_000) . {$bad}", 1];
        yield 'comments that never end' => ["str_repeat('/*', 1_000_000) . {$bad}", 1];
        yield 'opening braces' => ["str_repeat('{', 2_000_000) . {$bad}", 1];
        yield 'semicolons' => ["'.thallo-block{' . str_repeat(';', 2_000_000) . 'width:0 !important}'", 1];
        yield 'mentions' => ["str_repeat('/* @import */.thallo-blockade{width:0 !important}', 40_000) . {$bad}", 1];
        yield 'one mention and deep brackets' => [
            "'/* @import */' . str_repeat('{', 200_000) . str_repeat('}', 200_000) . {$bad}",
            1,
        ];
        yield 'a long harmless selector' => [
            "str_repeat('.card:not(.thallo-block),', 20_000) . '.a{width:0 !important}' . {$bad}",
            1,
        ];
        yield '5 MB of ordinary rules' => [
            "str_repeat(\".a{color:red}\\n.thallo-block{width:1px}\\n\", 128_000) . {$bad}",
            1,
        ];
    }

    /** In a process of its own: 128 MB, no compiled patterns, and stopped if it takes too long. */
    #[DataProvider('largeStylesheets')]
    public function testAVeryLargeStylesheetIsReadQuicklyAndInFull(string $css, int $problems): void
    {
        $process = new Process([
            PHP_BINARY, '-d', 'memory_limit=128M', '-d', 'pcre.jit=0', '-d', 'display_errors=stderr', '-r',
            'require ' . var_export(dirname(__DIR__, 3) . '/vendor/autoload.php', true) . ';'
                . 'echo count(\\' . ThemeCssLint::class . "::problems({$css}));",
        ], timeout: 20);
        $process->run();

        self::assertSame((string) $problems, $process->getOutput(), substr($process->getErrorOutput(), 0, 300));
    }
}
