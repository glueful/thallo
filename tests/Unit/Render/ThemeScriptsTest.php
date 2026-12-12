<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render;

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

    public function testManyScriptsAreFoundQuicklyAndTheListIsCut(): void
    {
        $shapes = [
            'a.twig' => [
                "{{ 'javascript:x' }}\n", "{{ 'javascript:x' }}", "<script></script>\n", '<script></script>',
                "<a onclick=x>\n", '{{{{', "{{ \"a\" }}<!-- -- >", '<!--x--><', '<a/srcdoc="<b onclick=x>">' . "\n",
            ],
            'a.svg' => ["<script></script>\n", '<style></style>', "<a href='javascript:x'/>\n"],
        ];
        foreach ($shapes as $file => $texts) {
            foreach ($texts as $text) {
                file_put_contents("{$this->dir}/{$file}", str_repeat($text, intdiv(2_000_000, strlen($text))));
                $start = hrtime(true);
                $rows = ThemeScripts::in($this->dir, [$file]);

                self::assertLessThan(5.0, (hrtime(true) - $start) / 1e9, $text);
                self::assertLessThanOrEqual(ThemeScripts::MAX_ROWS + 1, count($rows), $text);
            }
        }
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
