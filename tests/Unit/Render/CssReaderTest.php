<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Thallo\Render\Themes\Check\CssReader;

/** Rules and declarations as a browser reads them (CSS Syntax Module Level 3). */
final class CssReaderTest extends TestCase
{
    /** @return iterable<string, array{string, list<string>}> CSS => what is read, as `line what` */
    public static function stylesheets(): iterable
    {
        yield 'nothing' => ['', []];
        yield 'a rule' => ["a , b{\n color : red ; width:1px!important}", [
            '1 rule [a , b]', '2 color=red', '2 width=1px !', '2 end',
        ]];
        yield 'at-rules' => ["@media print{a{b:c}}\n@import 'x';@LAYER a;@font-face{src:url(a;b)}", [
            '1 @media [print] {', '1 rule [a]', '1 b=c', '1 end', '1 end',
            "2 @import ['x']", '2 @layer [a]', '2 @font-face [] {', '2 src=url(a;b)', '2 end',
        ]];
        yield 'nested rules' => ['a{b:c;&:hover{d:e}f:hover{g:h}i:j}', [
            '1 rule [a]', '1 b=c', '1 rule [&:hover]', '1 d=e', '1 end', '1 rule [f:hover]', '1 g=h', '1 end',
            '1 i=j', '1 end',
        ]];
        yield 'braces, semicolons and comments in strings' => ['a{b:"}/*";c:\'{;\\\'}\';d:e}', [
            '1 rule [a]', '1 b="}/*"', "1 c='{;\\'}'", '1 d=e', '1 end',
        ]];
        yield 'a string goes on over an escaped line break' => ["a{b:\"x\\\ny}\";c:d}", [
            '1 rule [a]', "1 b=\"x\\\ny}\"", '2 c=d', '2 end',
        ]];
        yield 'a string ends at a line break' => ["a{b:\"x\n;c:d}", ['1 rule [a]', '2 c=d', '2 end']];
        yield 'comments' => ["/*{*/a/*}\n*/b{/*;*/c/**/:/*x*/d/*;*/!/**/important/*y*/}", [
            "1 rule [a/*}\n*/b]", '2 c=d !', '2 end',
        ]];
        yield 'a comment in a name parts it' => ['a{co/**/lor:red;b:c}', ['1 rule [a]', '1 b=c', '1 end']];
        yield 'a comment that never ends' => ['a{b:c;/*d:e}', ['1 rule [a]', '1 b=c']];
        yield 'an end that never comes' => ['a{b:c;d:e ! important', ['1 rule [a]', '1 b=c', '1 d=e !']];
        yield 'a string that never ends' => ['a{b:"c;d:e}', ['1 rule [a]', '1 b="c;d:e}']];
        yield 'escaped names' => ['a{p\\61 dding:1px;\\70 AD\\000064ing:2px !\\69mportant}', [
            '1 rule [a]', '1 padding=1px', '1 padding=2px !', '1 end',
        ]];
        yield 'an escaped brace' => ['a\\{b{c:d}', ['1 rule [a\\{b]', '1 c=d', '1 end']];
        yield 'important only at the end' => ['a{b:c !important d;e:f !x;g:! important;h:i !important !important}', [
            '1 rule [a]', '1 end',
        ]];
        yield 'important in brackets or a string' => ['a{b:var(--c,!important);d:"!important"}', [
            '1 rule [a]', '1 b=var(--c,!important)', '1 d="!important"', '1 end',
        ]];
        yield 'a custom property holds anything' => ['a{--B:{c:d;e:f};--g:;h:i}', [
            '1 rule [a]', '1 --B={c:d;e:f}', '1 --g=', '1 h=i', '1 end',
        ]];
        yield 'brackets hold braces and semicolons' => ['a[b="{"]:is([c={;}]){d:e(;{)});f:g}', [
            '1 rule [a[b="{"]:is([c={;}])]', '1 d=e(;{)})', '1 f=g', '1 end',
        ]];
        yield 'an address holds anything but its end' => [
            'a{b:URL( data:x;{}/*,y\\)z );c:d;e:url("x;)");f:my-url(/*)*/)}',
            ['1 rule [a]', '1 b=URL( data:x;{}/*,y\\)z )', '1 c=d', '1 e=url("x;)")', '1 f=my-url(/*)*/)',
                '1 end'],
        ];
        yield 'a number escape takes the space after it' => ["a{b:\"\\a\n\";c:url(\\29 x);d:url(x y);e:f}", [
            '1 rule [a]', "1 b=\"\\a\n\"", '2 c=url(\\29 x)', '2 e=f', '2 end',
        ]];
        yield 'what is neither is passed over' => ['a{;b;c d:e;*f:g;:h;1i:j;k:l)}', ['1 rule [a]', '1 end']];
        yield 'a line of nothing before a nested rule' => ['z{x;a{b:c}}', [
            '1 rule [z]', '1 rule [a]', '1 b=c', '1 end', '1 end',
        ]];
        // Only in a rule does a semicolon end what comes before it.
        yield 'a semicolon before a rule' => ['a{};b{c:d}e{f:g}', [
            '1 rule [a]', '1 end', '1 rule []', '1 c=d', '1 end', '1 rule [e]', '1 f=g', '1 end',
        ]];
        yield 'a semicolon before a rule in an at-rule' => ['@media x{;b{c:d}e{f:g}}', [
            '1 @media [x] {', '1 rule []', '1 c=d', '1 end', '1 rule [e]', '1 f=g', '1 end', '1 end',
        ]];
        yield 'a semicolon in an at-rule in a rule' => ['a{@media x{;b{c:d}}}', [
            '1 rule [a]', '1 @media [x] {', '1 rule [b]', '1 c=d', '1 end', '1 end', '1 end',
        ]];
        yield 'a declaration outside a rule' => ['b:c;d{e:f}g:h', ['1 rule []', '1 e=f', '1 end']];
        yield 'a custom property outside a rule' => ['--x:a{b:c}d{--y :{e:f}}--x : g;h{i:j}', [
            '1 rule []', '1 b=c', '1 end', '1 rule [d]', '1 --y={e:f}', '1 end', '1 rule []', '1 i=j', '1 end',
        ]];
        yield 'a scope takes declarations' => ['@scope(a){b:c;;d{e:f}}', [
            '1 @scope [(a)] {', '1 b=c', '1 rule [d]', '1 e=f', '1 end', '1 end',
        ]];
        yield 'a custom property in an at-rule' => ['@media x{--x:a{}b{c:d}}a{@media x{--x:a{}b{c:d}}}', [
            '1 @media [x] {', '1 rule []', '1 end', '1 rule [b]', '1 c=d', '1 end', '1 end',
            '1 rule [a]', '1 @media [x] {', '1 --x=a{}b{c:d}', '1 end', '1 end',
        ]];
        yield 'HTML comment marks in a value' => ['a{b:c <!-- !important;d:e --> !important;f:<!--!important}', [
            '1 rule [a]', '1 b=c <!-- !', '1 d=e --> !', '1 f=<!-- !', '1 end',
        ]];
        // They are left out between the rules of a stylesheet, so only once the layer has ended.
        yield 'HTML comment marks between rules' => ['<!--a{b:c}}<!-- -->a{b:c}--><!--d<!--{e:f}<!--@media x{}', [
            '1 rule [<!--a]', '1 b=c', '1 end', '1 rule [a]', '1 b=c', '1 end', '1 rule [d<!--]', '1 e=f', '1 end',
            '1 @media [x] {', '1 end',
        ]];
        yield 'names with their marks in' => ['a-->b{--->c:d;-->e:f;g:h}', ['1 rule [a-->b]', '1 g=h', '1 end']];
        yield 'an at-rule after the layer has ended' => ['}@import x;a{b:c}@x }y;d{e:f}', [
            '1 @import [x]', '1 rule [a]', '1 b=c', '1 end', '1 @x [}y]', '1 rule [d]', '1 e=f', '1 end',
        ]];
        // The site puts the stylesheet in `@layer theme { }`, which the first brace too many ends.
        yield 'a closing brace too many' => ["}a{b:c}\n}a{b:c}", [
            '1 rule [a]', '1 b=c', '1 end', '2 rule []', '2 b=c', '2 end',
        ]];
        yield 'a BOM' => ["\xEF\xBB\xBFa{b:c}", ['1 rule [a]', '1 b=c', '1 end']];
        yield 'CRLF' => ["a{\r\nb:c\r\n}", ['1 rule [a]', '2 b=c', '3 end']];
    }

    /** @param list<string> $expected */
    #[DataProvider('stylesheets')]
    public function testWhatItReads(string $css, array $expected): void
    {
        $read = [];
        foreach (CssReader::read($css) as $part) {
            $text = substr($css, $part['from'], $part['length']);
            $read[] = $part['line'] . ' ' . match ($part['kind']) {
                'rule' => $part['valid'] ? "rule [{$text}]" : 'rule []',
                'at-rule' => "@{$part['name']} [{$text}]" . ($part['opens'] ? ' {' : ''),
                'declaration' => "{$part['name']}={$text}" . ($part['important'] ? ' !' : ''),
                'end' => 'end',
            };
        }
        self::assertSame($expected, $read);
    }
}
