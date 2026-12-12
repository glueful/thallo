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
            "@namespace x;\n" . self::BAD . "\n@IMPORT 'a';@charset \"b\";/* @import */",
            ['1:@namespace', '2:padding', '3:@import', '3:@import', '3:@charset'],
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
            'require ' . var_export((new \ReflectionClass(ThemeCssLint::class))->getFileName(), true) . ';'
                . 'echo count(\\' . ThemeCssLint::class . "::problems({$css}));",
        ], timeout: 20);
        $process->run();

        self::assertSame((string) $problems, $process->getOutput(), substr($process->getErrorOutput(), 0, 300));
    }
}
