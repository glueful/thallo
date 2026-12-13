<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use Thallo\Render\Themes\Check\ThemeScripts;

/** A list that leaves something out reads as "there is nothing", so no file may cut it short unsaid. */
final class ThemeScriptsTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/theme_scripts_' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    private const UNSURE = 'may be a javascript: link; could not be read for certain';

    /** @return iterable<string, array{string, list<string>}> a template => what is listed */
    public static function templates(): iterable
    {
        $document = ['1 data: document'];
        yield 'a frame' => ['<iframe src="data:text/html,<b>x</b>"></iframe>', $document];
        yield 'an old frame' => ["<frame src='DATA:TEXT/HTML;base64,AA=='>", $document];
        yield 'an object' => ['<object data=" da&#116;a:application/xhtml+xml,x"></object>', $document];
        yield 'an embed' => ['<embed src=data:image/svg+xml,x>', $document];
        yield 'a type the template prints' => ['<iframe src="data:{{ type }},x"></iframe>', $document];
        yield 'a tag the template prints' => ['<{{ tag }} src="data:text/html,x">', $document];
        yield 'a frame from a string' => ["<iframe src=\"{{ 'data:text/html,x' }}\"></iframe>", $document];
        yield 'a frame in a frame' => [
            '<iframe srcdoc="<iframe src=\'data:text/html,x\'></iframe>"></iframe>',
            ['1 srcdoc with a script'],
        ];
        yield 'data that runs nothing' => [
            '<embed src="data:image/png;base64,AA=="><object data="data:,x"></object>'
                . '<iframe src="data:text/plain,x"></iframe><img src="data:image/svg+xml,x">'
                . '<a href="data:text/html,x">x</a>' . "{{ 'data:image/svg+xml,x' }}",
            [],
        ];

        $refresh = static fn (string $to): string => "<meta content=\"{$to}\" http-equiv=\"Refresh\">";
        yield 'a refresh to a script' => [$refresh("0; URL = 'javascript:x'"), ['1 meta refresh to javascript:']];
        yield 'a refresh without url=' => [$refresh('0;java&#10;script:x'), ['1 meta refresh to javascript:']];
        yield 'a refresh to data' => [$refresh('{{ n }},url=data:text/plain,x'), ['1 meta refresh to data:']];
        yield 'a refresh the template prints' => [
            '<meta {{ attrs }} content="0;url=data:text/html,x">',
            ['1 meta refresh to data:'],
        ];
        yield 'a refresh to join on' => [$refresh('0;url={{ x }}script:x'), ['1 ' . self::UNSURE]];
        yield 'a refresh before another link' => [
            "<meta content='0;url=javascript:x'\nhref='javascript:x' http-equiv=refresh>\n<b onclick=x>",
            ['1 meta refresh to javascript:', '2 javascript: link', '3 onclick handler'],
        ];
        yield 'another meta' => [
            $refresh('0;url=/x') . $refresh('5') . '<meta name="description" content="0;url=javascript:x">'
                . '<meta name="description" content="javascript: the parts">',
            [],
        ];

        yield 'a script in a style in an SVG' => [
            "<svg><style>\n<script>x</script></style></svg>",
            ['2 <script> tag'],
        ];
        yield 'a handler in a style in an SVG' => ['<svg><style><b onclick=x></style></svg>', ['1 onclick handler']];
        yield 'a script in a style in a second SVG' => [
            '<svg><svg></svg><style><script>x</script></style></svg>',
            ['1 <script> tag'],
        ];
        yield 'a style that mentions a script' => [
            "<style>/* no <script> here */ a:after{content:'<script>'}</style><svg><path/></svg>"
                . '<style>/* <script> */</style>',
            [],
        ];
        yield 'a comment in a style hides nothing after it' => [
            '<svg><style><!-- </style></svg><script>x</script>',
            ['1 <script> tag'],
        ];

        $link = ['1 javascript: link'];
        yield 'joined' => ["{{ 'java' ~ 'script:x' }}", $link];
        yield 'joined in a tag' => ["{% set a = ('JAVA' ~ \"\nscript\") ~ ':x' %}", $link];
        yield 'escaped' => ["{{ 'java\\x73cript:x' }}", $link];
        yield 'joined, on the line it starts' => ["{{ a\n~ 'java'\n~ 'script:x' }}", ['2 javascript: link']];
        $unsure = ['1 ' . self::UNSURE];
        yield 'joined with something between' => ["{{ 'java' ~ x ~ 'script:x' }}", $unsure];
        yield 'joined from a list' => ["{{ ['java', 'script:x']|join }}", $unsure];
        yield 'joined in a string' => ['{{ "java#{x}script:x" }}', $unsure];
        yield 'an end to join on' => ["{{ a ~ 'script:x' }}", $unsure];
        yield 'an end to join on, after a comment' => ["{{ a ~ # b\n ('script:x') }}", ['2 ' . self::UNSURE]];
        yield 'a start to join on' => ["{{ 'java' ~ a }}", $unsure];
        yield 'joined in the address' => ['<a href="java{{ x }}script:x">', $link];
        yield 'an end in the address' => ['<a href="{{ x }}script:x">', $unsure];
        yield 'a start in the address' => ['<a href="java{{ x }}">', $unsure];
        yield 'around a tag' => ['<a href="java{% if x %}script:x{% endif %}">', $link];
        yield 'other addresses' => [
            '<a href="{{ x }}"><a href="{{ scheme }}://{{ host }}"><a href="{{ x }}:80"><a href="mail{{ x }}to:a">'
                . '<a href="/java{{ x }}"><a href="j{{ x }}"><img src="{{ a }}{{ b }}">',
            [],
        ];
        yield 'other strings' => [
            "{{ 'java' }}{{ lang == 'javascript' ? 'The JavaScript: parts' : 'a: b' }}{{ 'learn javascript: now' }}"
                . "{{ 'script' ~ x }}{{ 'a' ~ ':' }}{{ ['java', 'php']|join }}{{ 'transcript: x' }}",
            [],
        ];
        yield 'labels' => [
            "{{ 'Script:' }}{% set label = 'Script:' %}{{ 'JavaScript' ~ v }}{{ \"JavaScript#{v}\" }}"
                . "{{ v ? 'Script: x' : 'JavaScript' }}{{ 'Script:' ~ v }}{{ v|default('Script:') }}",
            [],
        ];
    }

    /** @param list<string> $expected */
    #[DataProvider('templates')]
    public function testWhatATemplateRuns(string $source, array $expected): void
    {
        self::assertSame($expected, $this->found('a.twig', $source));
    }

    /** @return iterable<string, array{string, list<string>}> an SVG file => what is listed */
    public static function drawings(): iterable
    {
        $script = "<svg xmlns='http://www.w3.org/2000/svg'>\n<script>x</script></svg>";
        $found = ['2 <script> tag'];
        foreach (['UTF-16LE' => "\xFF\xFE", 'UTF-16BE' => "\xFE\xFF"] as $encoding => $mark) {
            $encoded = mb_convert_encoding($script, $encoding, 'UTF-8');
            yield "{$encoding}, marked" => [$mark . $encoded, $found];
            yield "{$encoding}, not marked" => [$encoded, $found];
            yield "{$encoding}, after a line break" => [
                $mark . mb_convert_encoding("\n" . $script, $encoding, 'UTF-8'),
                ['3 <script> tag'],
            ];
        }
        yield 'an encoding not read here' => [
            "<?xml version='1.0' encoding='ISO-2022-JP'?><svg/>",
            ['1 could not be read to its end; treat it as holding scripts'],
        ];
        yield 'an encoding like ASCII' => ["<?xml version='1.0' encoding='windows-1252'?><svg/>", []];
        yield 'a script in a style' => ['<svg><style><script>x</script></style></svg>', ['1 <script> tag']];
        yield 'a frame in a style' => [
            '<svg><style><iframe src="data:text/html,x"/></style></svg>',
            ['1 data: document'],
        ];
        yield 'text in a style' => ['<svg><style><![CDATA[ <script>a</script> ]]></style></svg>', []];
        yield 'a script after the text in a style' => [
            "<svg><style><![CDATA[<a>]]>\n<script>x</script><![CDATA[ </style></svg>",
            ['2 <script> tag'],
        ];
        yield 'plain styles' => ['<svg><style>a > b { fill: red }</style><path/></svg>', []];
    }

    /** @param list<string> $expected */
    #[DataProvider('drawings')]
    public function testWhatAnSvgRuns(string $source, array $expected): void
    {
        self::assertSame($expected, $this->found('a.svg', $source));
    }

    public function testAScriptAfterAVeryLongCommentIsFound(): void
    {
        foreach ([1_000_000, 3_000_000] as $bytes) {
            $long = str_repeat('x', $bytes);
            $script = "\n<script>evil()</script>";
            self::assertSame(['2 <script> tag'], $this->found('a.twig', "<!-- {$long} -->{$script}"));
            self::assertSame(['2 <script> tag'], $this->found('a.svg', "<!-- {$long} -->{$script}"));
            self::assertSame(['2 <script> tag'], $this->found('a.twig', "{# {$long} #}{$script}"));
            self::assertSame(
                ['2 <script> tag'],
                $this->found('a.twig', "{% verbatim %}{$long}{% endverbatim %}{$script}"),
            );
            self::assertSame(
                ['2 <script> tag'],
                $this->found('a.twig', '{{ a' . str_repeat('+a', $bytes >> 1) . " }}{$script}"),
            );
        }
    }

    public function testManyScriptsAreFoundInTimeThatGrowsWithTheFileAndTheListIsCut(): void
    {
        $shapes = [
            'a.twig' => [
                "{{ 'javascript:x' }}\n", "{{ 'javascript:x' }}", "<script></script>\n", '<script></script>',
                "<a onclick=x>\n", '{{{{', "{{ 'a' ~ 'java' ~ b }}", "{{ 'a' }}", '<svg><style></style>',
                '<a href="{{ a }}">', '<meta content="0;url={{ a }}">', '<iframe src="data:">',
                '<style><script></style>', "{{ \"a\" }}<!-- -- >", '<!--x--><', '<a/srcdoc="<b onclick=x>">' . "\n",
            ],
            'a.svg' => [
                "<script></script>\n", '<style></style>', "<a href='javascript:x'/>\n",
                '<style><![CDATA[</style>', '<style><![CDATA[a]]>',
            ],
        ];
        foreach ($shapes as $file => $texts) {
            foreach ($texts as $text) {
                // Twice as much takes twice as long, where a pattern that looks back over all of it takes four
                // times. Measured again before it counts: a busy machine makes a run slower, not two in a row.
                for ($try = 1; $try <= 3; $try++) {
                    $once = $this->secondsFor($file, $text, 500_000);
                    $twice = $this->secondsFor($file, $text, 1_000_000);
                    if ($twice < 3 * $once + 0.1) {
                        break;
                    }
                }
                self::assertLessThan(3 * $once + 0.1, $twice, $text);
            }
        }
    }

    /** The processor's time, which goes on only while this process has it: what else is running does not count. */
    private function secondsFor(string $file, string $text, int $bytes): float
    {
        file_put_contents("{$this->dir}/{$file}", str_repeat($text, intdiv($bytes, strlen($text))));
        $now = static function (): float {
            $used = getrusage();
            return $used['ru_utime.tv_sec'] + $used['ru_utime.tv_usec'] / 1e6
                + $used['ru_stime.tv_sec'] + $used['ru_stime.tv_usec'] / 1e6;
        };
        $start = $now();
        $rows = ThemeScripts::in($this->dir, [$file]);
        $seconds = $now() - $start;
        self::assertLessThanOrEqual(ThemeScripts::MAX_ROWS + 1, count($rows), $text);
        return $seconds;
    }

    public function testACutListKeepsTheFirstRowsAndSaysThereAreMore(): void
    {
        $max = ThemeScripts::MAX_ROWS;
        self::assertCount($max, $this->found('a.twig', str_repeat("<b onclick=x>\n", $max)));

        $rows = $this->found('a.twig', str_repeat("<b onclick=x>\n{{ 'javascript:x' }}\n", $max));

        self::assertCount($max + 1, $rows);
        self::assertSame(['1 onclick handler', '2 javascript: link'], array_slice($rows, 0, 2));
        self::assertSame($max . ' javascript: link', $rows[$max - 1]);
        self::assertSame(($max + 1) . ' more from here on, not listed', $rows[$max]);
    }

    public function testALetterOutsideAsciiOpensNoTag(): void
    {
        self::assertSame(['1 <script> tag'], $this->found('a.twig', '<é <script>'));
    }

    public function testALongNameIsCut(): void
    {
        $rows = $this->found('a.twig', '<b on' . str_repeat('x', 100_000) . '=1>');

        self::assertCount(1, $rows);
        self::assertLessThan(200, strlen($rows[0]));
    }

    /** With a limit every pattern fails at, so the failure itself is what is tested. */
    public function testAFileThatCannotBeReadToItsEndIsListed(): void
    {
        file_put_contents($this->dir . '/a.twig', '<b class="x">');
        file_put_contents($this->dir . '/a.svg', '<b class="x">');
        $process = new Process([
            PHP_BINARY, '-d', 'pcre.jit=0', '-d', 'pcre.backtrack_limit=0', '-r',
            'require ' . var_export((new \ReflectionClass(ThemeScripts::class))->getFileName(), true) . ';'
                . 'echo json_encode(\\' . ThemeScripts::class . '::in('
                . var_export($this->dir, true) . ', ["a.svg", "a.twig"]));',
        ]);
        $process->mustRun();

        $what = 'could not be read to its end; treat it as holding scripts';
        self::assertSame([
            ['file' => 'a.svg', 'line' => 1, 'what' => $what],
            ['file' => 'a.twig', 'line' => 1, 'what' => $what],
        ], json_decode($process->getOutput(), true));

        self::assertSame($what, ThemeScripts::in($this->dir, ['gone.svg'])[0]['what']);
    }

    /** @return list<string> */
    private function found(string $file, string $source): array
    {
        file_put_contents("{$this->dir}/{$file}", $source);
        return array_map(
            static fn (array $row): string => "{$row['line']} {$row['what']}",
            ThemeScripts::in($this->dir, [$file]),
        );
    }
}
