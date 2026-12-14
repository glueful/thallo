<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Thallo\Render\Themes\Store\ThemeManifest;

/** A theme.json under another name is otherwise the same, to the letter. */
final class ThemeManifestTest extends TestCase
{
    #[DataProvider('manifests')]
    public function testOnlyTheNameIsAnother(string $was, string $is): void
    {
        self::assertSame($is, ThemeManifest::named($was, 'aurora'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function manifests(): iterable
    {
        yield 'everything else' => [
            "\n{\n\t\"x-tool\" : {\"name\": \"inner\", \"n\": 1.0, \"big\": 12345678901234567890, \"e\": 1E+2},\n"
                . "  \"name\":   \"Old, \\\"one\\\" {\" ,\n"
                . "  \"title\": \"Z\\u00fcrich é \\/\", \"empty\": {}, \"l\": []\n}\n\n",
            "\n{\n\t\"x-tool\" : {\"name\": \"inner\", \"n\": 1.0, \"big\": 12345678901234567890, \"e\": 1E+2},\n"
                . "  \"name\":   \"aurora\" ,\n  \"title\": \"Z\\u00fcrich é \\/\", \"empty\": {}, \"l\": []\n}\n\n",
        ];
        yield 'on one line' => ['{"name":"a","version":"1"}', '{"name":"aurora","version":"1"}'];
        yield 'windows line ends' => ["{\r\n  \"name\": \"a\"\r\n}\r\n", "{\r\n  \"name\": \"aurora\"\r\n}\r\n"];
        yield 'no name' => ["{\n  \"version\": \"1\"\n}", "{\n  \"version\": \"1\",\n  \"name\": \"aurora\"\n}"];
        yield 'nothing at all' => ['{ }', '{"name": "aurora"}'];
        yield 'a name that is no text' => ['{"name": ["a", {"b": 1}], "c": 2}', '{"name": "aurora", "c": 2}'];
        $key = 'n' . chr(92) . 'u0061me'; // as JSON may spell it
        yield 'the key spelled otherwise' => ["{\"{$key}\": \"a\"}", "{\"{$key}\": \"aurora\"}"];
        // Whoever reads it goes by the last.
        yield 'two names' => ['{"name": "a", "name": "b"}', '{"name": "aurora", "name": "aurora"}'];
        yield 'numbers as keys' => ['{"7": 1, "": 2, "name": "a"}', '{"7": 1, "": 2, "name": "aurora"}'];
    }

    public function testACopyHasACardOfItsOwn(): void
    {
        $was = "{\n  \"title\": \"T\",\n  \"name\": \"a\",\n  \"tags\": [\"x\", \"y\"],\n  \"colors\": {},\n"
            . "  \"author\": \"A\"\n}\n";
        self::assertSame(
            "{\n  \"name\": \"b\",\n  \"colors\": {},\n  \"description\": \"A copy of the a theme.\"\n}\n",
            ThemeManifest::copied($was, 'b', 'a'),
        );
    }

    /** @return iterable<string, array{string}> */
    public static function whatIsNone(): iterable
    {
        yield 'nothing' => [''];
        yield 'a list' => ['[{"name": "a"}]'];
        yield 'a text' => ['"{}"'];
        yield 'cut off' => ['{"name": "a"'];
        yield 'two of them' => ['{"name": "a"}{}'];
        yield 'too deep' => ['{"name": "a", "b": ' . str_repeat('[', 600) . str_repeat(']', 600) . '}'];
        yield 'a byte order mark' => ["\u{FEFF}{\"name\": \"a\"}"];
        yield 'not UTF-8' => ["{\"name\": \"a\", \"b\": \"\xFF\"}"];
    }

    #[DataProvider('whatIsNone')]
    public function testWhatIsNoManifestIsRefused(string $json): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ThemeManifest::named($json, 'aurora');
    }

    /** A hostile one of 1 MB, which is the most that an upload may have. */
    public function testALargeOneIsRead(): void
    {
        $text = str_repeat('\\"{', 300_000);
        $was = '{"a": "' . $text . '", "name": "x"}';
        self::assertSame('{"a": "' . $text . '", "name": "aurora"}', ThemeManifest::named($was, 'aurora'));
        $list = '{"name": "x", "a": [' . str_repeat('1,', 400_000) . '1]}';
        self::assertStringStartsWith('{"name": "aurora", "a": [1,', ThemeManifest::named($list, 'aurora'));
    }
}
