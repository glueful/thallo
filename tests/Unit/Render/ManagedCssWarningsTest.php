<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use Thallo\Render\Style\ThemeCssLint;
use Thallo\Render\Themes\Check\ManagedCssWarnings;

/** An `!important` in a block rule that ThemeCssLint does not see, and a browser does. */
final class ManagedCssWarningsTest extends TestCase
{
    private const MISSED = '.thallo-block-hero{padding:1px ! important}';

    /** @return iterable<string, array{string, list<string>}> CSS => line:property (the rule named) */
    public static function missed(): iterable
    {
        yield 'before a nested rule' => [
            ".thallo-block{color:red !important;\n&:hover{z-index:1}}",
            ['1:color (.thallo-block)'],
        ];
        yield 'in a nested rule' => [
            ".thallo-block{\n&:hover{width:1px !important}\n img{margin:0 !important}}",
            ['2:width (&:hover, inside .thallo-block)', '3:margin (img, inside .thallo-block)'],
        ];
        yield 'in a nested at-rule' => [
            '.thallo-block{@media print{width:1px !important}}',
            ['1:width (.thallo-block)'],
        ];
        yield 'a space' => ['.thallo-block{padding:1px ! important}', ['1:padding (.thallo-block)']];
        yield 'a line break' => [".thallo-block{padding:1px !\nimportant}", ['1:padding (.thallo-block)']];
        yield 'after a brace in a string' => [
            ".thallo-block:after{content:\"}\";\ncolor:red !important}",
            ['2:color (.thallo-block:after)'],
        ];
        yield 'after a comment in a string' => [
            ".a{content:\"/*\"}\n.thallo-block{color:red !important}/* */",
            ['2:color (.thallo-block)'],
        ];
        yield 'after a semicolon in an address' => [
            '.thallo-block{background:url("data:image/png;base64,AA==") !important}',
            ['1:background (.thallo-block)'],
        ];
        yield 'in a last block that never ends' => [
            '.thallo-block{padding:1px !important',
            ['1:padding (.thallo-block)'],
        ];
        yield 'after a custom property outside a rule' => [
            '--x:a{}.thallo-block{color:red! important}',
            ['1:color (.thallo-block)'],
        ];
        yield 'after one that could be a selector' => [
            '--x:hover{}.thallo-block{color:red ! important}',
            ['1:color (.thallo-block)'],
        ];
        yield 'after one in an at-rule' => [
            '@media print{--x:a{}.thallo-block{color:red! important}}',
            ['1:color (.thallo-block)'],
        ];
        yield 'after an HTML comment mark in a value' => [
            '.thallo-block{color:var(--y) <!-- ! important}',
            ['1:color (.thallo-block)'],
        ];
        yield 'after an HTML comment mark between rules' => [
            '}<!--.thallo-block{color:red! important}',
            ['1:color (.thallo-block)'],
        ];
        yield 'an escaped property' => ['.thallo-block{p\\61 dding:1px !important}', ['1:padding (.thallo-block)']];
        yield 'an escaped important' => ['.thallo-block{width:1px !\\69mportant}', ['1:width (.thallo-block)']];
        yield 'an escaped class' => ['.thallo-bl\\6f ck{width:1px !important}', ['1:width (.thallo-bl\\6f ck)']];
        yield 'a class in a list that counts' => [
            ':is(.a,.thallo-block-b){width:1px ! important}',
            ['1:width (:is(.a,.thallo-block-b))'],
        ];
        yield 'the same line as one the rules report' => [
            '.thallo-block{width:1px !important}.thallo-block a{width:1px ! important}',
            ['1:width (.thallo-block a)'],
        ];
        yield 'before one the rules report' => [
            '.thallo-block a{width:1px ! important}.thallo-block{width:1px !important}',
            ['1:width (.thallo-block a)'],
        ];
        yield 'twice in one rule, one reported' => [
            '.thallo-block{width:1px !important;width:1px ! important}',
            ['1:width (.thallo-block)'],
        ];
    }

    /** @param list<string> $expected */
    #[DataProvider('missed')]
    public function testWhatTheRulesMissIsAWarning(string $css, array $expected): void
    {
        self::assertSame($expected, array_map(static function (array $warning): string {
            self::assertSame(1, preg_match(
                '/\A!important on managed property (\S+) in a block rule (\(.*\)) would defeat managed settings\z/',
                $warning['message'],
                $m,
            ), $warning['message']);
            return "{$warning['line']}:{$m[1]} {$m[2]}";
        }, ManagedCssWarnings::in($css)));
    }

    /** @return iterable<string, array{string}> */
    public static function harmless(): iterable
    {
        foreach (ThemeCssLintTest::stylesheets() as $name => [$css, $problems]) {
            if ($problems !== []) {
                yield 'reported already: ' . $name => [$css];
            }
        }
        yield 'reported with a comment in the class' => ['.thallo-/**/block{color:red !important}'];
        yield 'a comment in the class' => ['.thallo/**/-block{color:red ! important}'];
        yield 'reported in a nested rule' => ['a{color:red;.thallo-block{width:0 !important}}'];
        yield 'reported, with a comment that starts in an attribute' => [
            '[a="/*"].thallo-block{color:red}[b="*/"].thallo-block{width:0 !important}',
        ];
        yield 'reported, with a comment mark in an attribute' => ['[a="/* */"].thallo-block{width:0 !important}'];
        yield 'reported, with a brace in an attribute' => ['[a="}"].thallo-block{width:0 !important}'];
        yield 'reported, where a browser starts again' => ['--x:a{}.thallo-block{color:red!important}'];
        yield 'reported, after an HTML comment mark' => ['.thallo-block{color:var(--y) <!-- !important}'];
        yield 'another property' => ['.thallo-block{z-index:1 ! important;--color:red ! important}'];
        yield 'not important' => ['.thallo-block{content:"! important";color:var(--a,! important);width:1px}'];
        yield 'important in a comment' => ['.thallo-block{color:red/*! important*/;&:hover{}}'];
        yield 'a rule of the theme\'s own' => ['.site{width:1px ! important}'];
        yield 'another class' => ['.thallo-blockade,.x-thallo-block,.Thallo-Block{width:1px ! important}'];
        yield 'another name' => ['#thallo-block,thallo-block,[a=".thallo-block"]{width:1px ! important}'];
        yield 'everything but a block' => ['.card:not(.thallo-block){width:1px ! important}'];
        yield 'what holds a block' => ['.card:has(> .thallo-block){width:1px ! important}'];
        yield 'nested, but not in a block' => ['.thallo-block{.a:not(&){width:1px ! important}}'];
        yield 'keyframes' => ['@keyframes k{.thallo-block{width:1px ! important}}'];
        yield 'an at-rule no browser knows' => ['@nope{.thallo-block{width:1px ! important}}'];
        yield 'a rule a browser drops' => [
            '.a,,.thallo-block{width:1px ! important}.thallo-block!{width:1px ! important}',
        ];
        yield 'a rule after a semicolon' => ['a{};.thallo-block{width:1px ! important}'];
        yield 'a rule after a semicolon in an at-rule' => ['@media print{;.thallo-block{width:1px ! important}}'];
        yield 'a rule after an HTML comment mark in the layer' => ['<!--.thallo-block{width:1px ! important}'];
        yield 'in a custom property outside a rule' => ['--x:.thallo-block{width:1px ! important}'];
        yield 'a commented rule' => ['/*' . self::MISSED . '*/'];
        yield 'a rule in a comment that never ends' => ['/*' . self::MISSED];
        yield 'a rule in a string' => ['a{content:"' . self::MISSED . '"}'];
        yield 'a block after a nested block ends' => ['.thallo-block{a{}}.b{width:1px ! important}'];
    }

    #[DataProvider('harmless')]
    public function testNothingElseIs(string $css): void
    {
        self::assertSame([], ManagedCssWarnings::in($css));
    }

    public function testThePropertiesAreTheManagedOnes(): void
    {
        foreach (ThemeCssLint::MANAGED_PROPERTIES as $property) {
            self::assertCount(1, ManagedCssWarnings::in(".thallo-block{{$property}:0 ! important}"), $property);
        }
    }

    public function testALongListIsCutAndSaysSo(): void
    {
        $all = ManagedCssWarnings::in(str_repeat(self::MISSED . "\n", ManagedCssWarnings::MAX_WARNINGS));
        self::assertCount(ManagedCssWarnings::MAX_WARNINGS, $all);
        self::assertStringContainsString('padding', end($all)['message']);

        $cut = ManagedCssWarnings::in(str_repeat(self::MISSED . "\n", ManagedCssWarnings::MAX_WARNINGS + 20));
        self::assertCount(ManagedCssWarnings::MAX_WARNINGS + 1, $cut);
        self::assertStringContainsString('more like these', end($cut)['message']);
        self::assertSame(ManagedCssWarnings::MAX_WARNINGS + 1, end($cut)['line']);
    }

    /** Past the fiftieth problem the rules only say there are more, and those are not missed ones. */
    public function testWhatTheRulesStopListingIsNotAWarning(): void
    {
        $reported = str_repeat(".thallo-block{width:0 !important}\n", ThemeCssLint::MAX_PROBLEMS + 100);

        self::assertSame([], ManagedCssWarnings::in($reported));
        self::assertCount(1, ManagedCssWarnings::in(self::MISSED . "\n" . $reported));
    }

    /** @return iterable<string, array{string, int}> PHP that makes the stylesheet => rows */
    public static function largeStylesheets(): iterable
    {
        $missed = "'" . self::MISSED . "'";
        $more = ManagedCssWarnings::MAX_WARNINGS + 1;
        yield 'a megabyte of ordinary rules' => [
            "str_repeat(\".a{color:red}\\n.thallo-block{width:1px}\\n\", 28_000) . {$missed}",
            1,
        ];
        yield 'block rules' => ["str_repeat({$missed}, 50_000)", $more];
        yield 'opening braces' => ["str_repeat('{', 250_000) . {$missed}", 0];
        yield 'closing braces' => ["str_repeat('}', 250_000) . {$missed}", 0];
        yield 'opening brackets' => ["str_repeat('(', 250_000) . {$missed}", 0];
        yield 'nested blocks' => [
            "str_repeat('.thallo-block{', 50_000) . str_repeat('width:0 ! important}', 50_000)",
            $more,
        ];
        yield 'rules that look like declarations' => ["str_repeat('a:hover{', 50_000) . {$missed}", 1];
        yield 'semicolons' => ["'.thallo-block{' . str_repeat(';', 250_000) . 'width:0 ! important}'", 1];
        yield 'comments' => ["str_repeat('/**/', 125_000) . {$missed}", 1];
        yield 'comments that never end' => ["str_repeat('/*', 250_000) . {$missed}", 0];
        yield 'quotes' => ["str_repeat('\"', 250_000) . {$missed}", 0];
        yield 'backslashes' => ["str_repeat('\\\\', 250_000) . {$missed}", 1];
        yield 'a long selector with many declarations' => [
            "str_repeat('.thallo-block,', 8_000) . 'a{' . str_repeat('width:0 ! important;', 1_000) . '}'",
            $more,
        ];
        yield 'one long value' => ["'.thallo-block{width:' . str_repeat('a ', 250_000) . '! important}'", 1];
        yield 'imports' => ["str_repeat('@import x;', 200_000) . {$missed}", 0];
    }

    #[DataProvider('largeStylesheets')]
    public function testAVeryLargeStylesheetIsReadInFullAndInLittleMemory(string $css, int $rows): void
    {
        $process = new Process([
            PHP_BINARY, '-d', 'memory_limit=32M', '-d', 'pcre.jit=0', '-d', 'display_errors=stderr', '-r',
            'require ' . var_export(dirname(__DIR__, 3) . '/vendor/autoload.php', true) . ';'
                . 'echo count(\\' . ManagedCssWarnings::class . "::in({$css}));",
        ], timeout: 60);
        $process->run();

        self::assertSame((string) $rows, $process->getOutput(), substr($process->getErrorOutput(), 0, 300));
    }
}
