<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use Thallo\Render\Templates\TemplateLimits;

/** What would end the PHP process that reads it is refused before Twig reads it. */
final class TemplateLimitsTest extends TestCase
{
    /**
     * In a child process, because without the limits these end it. It asks for the limits and reads the
     * graph, which is where activating a theme meets such a template.
     *
     * @param string $source PHP that makes the template
     */
    #[DataProvider('hostile')]
    public function testATemplateThatWouldEndPhpIsRefusedByAProcessThatSurvives(string $source, string $says): void
    {
        $process = self::child("\$source = {$source};"
            . 'echo json_encode(TemplateLimits::problems($source)), "\n";'
            . '$templates = ["big.twig" => $source, "page.twig" => "{% include \"big.twig\" %}"];'
            . 'echo count($graph->problems(new TemplateLayers(null, [], "/nowhere", $templates))), " survived";');
        $process->run();

        [$problems, $end] = explode("\n", $process->getOutput() . "\n");
        self::assertSame('0 survived', $end, substr($process->getErrorOutput(), 0, 300));
        $problems = json_decode($problems, true);
        self::assertCount(1, $problems);
        self::assertStringContainsString($says, $problems[0]['message']);
    }

    /** @return iterable<string, array{string, string}> */
    public static function hostile(): iterable
    {
        $size = 'and may have at most 512 KB';
        $tags = 'more than 500 tags inside each other';
        $steps = 'an expression of more than 500 steps';
        $parts = 'more than 80,000 names, values and signs';
        yield '2 MB of small tags' => ['str_repeat("{{ a }}", 300_000)', $size];
        yield '6,000 nested ifs' => [
            'str_repeat("{% if a %}", 6000) . "x" . str_repeat("{% endif %}", 6000)',
            $tags,
        ];
        yield '6,000 nested ifs with no end' => ['str_repeat("{% if a %}", 6000)', $tags];
        // Only the end of the tag that is open closes it, or else this would not count up.
        yield 'ifs with a value whose name starts like an end tag' => [
            'str_repeat("{%if a%}{{end}}", 6000) . "x" . str_repeat("{%endif%}", 6000)',
            $tags,
        ];
        yield 'ifs with names that end nothing' => [
            'str_repeat("{%if a%}{{ ending }}{{ endif }}", 6000)',
            $tags,
        ];
        foreach (
            [
                'of another tag' => '{%endfor%}',
                'of no tag' => '{%end%}',
                'of verbatim' => '{%endverbatim%}',
                'of a block with a value' => '{%block a b%}{%endblock%}',
                'of a set with a value' => '{%set a=b%}{%endset%}',
            ] as $of => $end
        ) {
            yield "an end tag {$of} in each if" => ["str_repeat('{%if a%}{$end}', 6000)", $tags];
        }
        yield 'end tags before the first if' => [
            'str_repeat("{%endif%}", 6000) . str_repeat("{%if a%}", 6000)',
            $tags,
        ];
        yield 'embeds inside each other' => [
            'str_repeat("{% embed \"a\" %}{% block b %}", 3000)'
                . ' . str_repeat("{% endblock %}{% endembed %}", 3000)',
            $tags,
        ];
        yield 'calls inside each other' => [
            '"{{ " . str_repeat("max(", 20_000) . "a" . str_repeat(")", 20_000) . " }}"',
            $steps,
        ];
        yield 'brackets inside each other' => [
            '"{{ " . str_repeat("[", 40_000) . "a" . str_repeat("]", 40_000) . " }}"',
            $steps,
        ];
        foreach (['|e', '~a', '.b', '[0]', '+a', ' and a', ' ? a : a', ' ?: a', ' ?? a'] as $step) {
            yield "a long chain of {$step}" => [
                '"{{ a" . str_repeat(' . var_export($step, true) . ', 12_000) . " }}"',
                $step === ' ?: a' || $step === ' ?? a' || $step === ' ? a : a' ? 'more than' : $steps,
            ];
        }
        yield 'a long chain of not' => ['"{{ " . str_repeat("not ", 40_000) . "a }}"', $steps];
        // Twig copies these, so each level doubles the last.
        yield 'default in default' => [
            '"{{ " . str_repeat("a|default(", 25) . "a" . str_repeat(")", 25) . " }}"',
            $parts,
        ];
        yield 'default on default' => ['"{{ a" . str_repeat(".b|default", 25) . " }}"', $parts];
        yield '?? in ??' => [
            '"{{ " . str_repeat("(", 20) . "a" . str_repeat("??a).b", 20) . " }}"',
            $parts,
        ];
        yield '?: in ?:' => ['"{{ " . str_repeat("(", 25) . "a" . str_repeat("?:a)", 25) . " }}"', $parts];
        yield 'small tags under 512 KB' => ['str_repeat("{{a??a}}", 60_000)', $parts];
        // These two pass the linter, and then the PHP that Twig makes of them is too much for PHP.
        yield 'keys in keys, many times' => [
            'str_repeat("{{" . str_repeat("a[", 496) . "a" . str_repeat("]", 496) . "}}", 80)',
            $parts,
        ];
        yield 'a long name around many values' => [
            '"{%block " . str_repeat("n", 20_000) . "%}" . str_repeat("{%set q%}{{a}}{%endset%}", 7000)'
                . ' . "{%endblock%}"',
            'a name of more than 500 characters',
        ];
        yield 'opening signs only' => ['str_repeat("{{", 250_000)', 'more than 100,000 times'];
    }

    /** Two at once would not fit, so one is let go before the next is read. */
    public function testManyTemplatesJustUnderTheLimitsAreReadOneAfterAnother(): void
    {
        $process = self::child('$source = str_repeat("{{a??a}}", 8700);'
            . 'echo count(TemplateLimits::problems($source));'
            . '$templates = ["a.twig" => $source, "b.twig" => $source, "c.twig" => $source];'
            . 'echo count($graph->problems(new TemplateLayers(null, [], "/nowhere", $templates))), " survived";');
        $process->run();

        self::assertSame('00 survived', $process->getOutput(), substr($process->getErrorOutput(), 0, 300));
    }

    /**
     * Each name is in the template once, and what is kept of it must be too: these took 1 GB and more.
     *
     * @param string $source PHP that makes the template
     */
    #[DataProvider('manyNamesAndManySteps')]
    public function testABlocksNameIsNotKeptForEveryStep(string $source): void
    {
        $process = self::child("\$source = {$source};"
            . 'echo count(TemplateLimits::problems($source));'
            . '$templates = ["a.twig" => "x", "page.twig" => $source];'
            . 'echo count($graph->problems(new TemplateLayers(null, [], "/nowhere", $templates))), " survived";');
        $process->run();

        self::assertSame('00 survived', $process->getOutput(), substr($process->getErrorOutput(), 0, 300));
    }

    /** @return iterable<string, array{string}> */
    public static function manyNamesAndManySteps(): iterable
    {
        yield 'blocks and uses' => [
            'implode("", array_map(fn ($i) => "{%block a$i%}{%endblock%}", range(1, 6000)))'
                . ' . str_repeat("{%use\"a.twig\"%}\n", 9000)',
        ];
        yield 'includes in a block with a long name' => [
            '"{%block " . str_repeat("n", 500) . "%}" . str_repeat("{%include\"a.twig\"%}\n", 12_000)'
                . ' . "{%endblock%}"',
        ];
        yield 'embeds in a block with a long name' => [
            '"{%block " . str_repeat("n", 500) . "%}"'
                . ' . str_repeat("{%embed\"a.twig\"%}{%endembed%}\n", 4000) . "{%endblock%}"',
        ];
    }

    /** With the memory that many servers give PHP. */
    private static function child(string $code): Process
    {
        $root = dirname(__DIR__, 3);
        return new Process([
            PHP_BINARY, '-d', 'memory_limit=256M', '-d', 'display_errors=stderr', '-r',
            'require ' . var_export($root . '/vendor/autoload.php', true) . ';'
                . 'use Thallo\Render\Templates\TemplateLimits;'
                . 'use Thallo\Render\Themes\Check\{TemplateDependencies, TemplateGraph, TemplateLayers};'
                . '$graph = new TemplateGraph(new TemplateDependencies('
                . 'new class extends \Twig\Extension\AbstractExtension {}));'
                . $code,
        ], timeout: 60);
    }

    /** @param string $template with `#` for what is inside */
    #[DataProvider('tagsWithABody')]
    public function testTagsAreCountedWhereTheyAreInsideEachOther(string $template): void
    {
        $nested = static function (int $levels) use ($template): string {
            [$open, $close] = explode('#', $template);
            return str_repeat($open, $levels) . 'x' . str_repeat($close, $levels);
        };

        self::assertSame([], TemplateLimits::problems($nested(500)));
        self::assertSame(
            [['line' => 1, 'message' => 'The template has more than 500 tags inside each other.']],
            TemplateLimits::problems($nested(501)),
        );
        self::assertSame([], TemplateLimits::problems(str_repeat(str_replace('#', 'x', $template), 2000)));
    }

    /** @return iterable<string, array{string}> */
    public static function tagsWithABody(): iterable
    {
        yield 'if' => ['{% if a %}#{% endif %}'];
        yield 'if with other branches' => ['{% if a %}{% elseif b %}{% else %}#{% endif %}'];
        yield 'for' => ['{%- for a in b -%}#{%- endfor -%}'];
        yield 'set' => ['{% set a %}#{% endset %}'];
        yield 'block' => ['{% block a %}#{% endblock a %}'];
        yield 'apply' => ['{% apply upper %}#{% endapply %}'];
        yield 'with' => ['{% with {a: 1} %}#{% endwith %}'];
        yield 'macro' => ['{% macro a(b = 1) %}#{% endmacro %}'];
        yield 'embed' => ['{% embed "a" %}#{% endembed %}'];
        yield 'autoescape' => ['{% autoescape %}#{% endautoescape %}'];
    }

    #[DataProvider('whatDoesNotNest')]
    public function testWhatHasNoBodyOrIsNotReadByTwigIsNotCounted(string $source): void
    {
        self::assertSame([], TemplateLimits::problems($source));
    }

    /** @return iterable<string, array{string}> */
    public static function whatDoesNotNest(): iterable
    {
        yield 'set with a value' => [str_repeat('{% set a = b %}', 3000)];
        yield 'a block with a value' => [str_repeat('{% block a b %}', 3000)];
        yield 'values with the name of a tag' => [str_repeat('{{ block }}{{ embed.html }}{{ if }}', 600)];
        yield 'include' => [str_repeat('{% include "a" %}', 3000)];
        yield 'a comment' => ['{# ' . str_repeat('{% if a %}', 6000) . ' #}'];
        yield 'verbatim' => ['{% verbatim %}' . str_repeat('{% if a %}', 6000) . '{% endverbatim %}'];
        yield 'a long list' => ['{{ [' . str_repeat("'a', ", 3000) . '] }}'];
        yield 'a long map' => ['{% set a = {' . str_repeat("'a': b.c|e, ", 1500) . '} %}'];
        yield 'a source Twig refuses' => ['{% if %}{{ "'];
        yield 'nothing' => [''];
    }

    public function testTheLineIsWhereTheLimitIsReached(): void
    {
        self::assertSame(501, TemplateLimits::problems(str_repeat("{% if a %}\n", 600))[0]['line']);
        self::assertSame(3, TemplateLimits::problems("a\n\n{{ a" . str_repeat('|e', 600) . ' }}')[0]['line']);
    }

    /** As ordinary as they come: the shipped ones, over and over. */
    public function testFourHundredKilobytesOfOrdinaryTemplatePass(): void
    {
        $shipped = '';
        $dir = dirname(__DIR__, 3) . '/packages/thallo-render/themes/default/templates';
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir)) as $file) {
            if ($file->isFile() && $file->getExtension() === 'twig') {
                $source = (string) file_get_contents($file->getPathname());
                self::assertSame([], TemplateLimits::problems($source), $file->getPathname());
                $shipped .= $source;
            }
        }
        $large = str_repeat($shipped, (int) ceil(400 * 1024 / strlen($shipped)));

        self::assertGreaterThanOrEqual(400 * 1024, strlen($large));
        self::assertLessThanOrEqual(512 * 1024, strlen($large));
        self::assertSame([], TemplateLimits::problems($large));
    }

    public function testAThemeMayHaveFiveMegabytesOfTemplates(): void
    {
        self::assertNull(TemplateLimits::ofTheme(5 * 1024 * 1024));
        self::assertSame(
            'The theme has 5.1 MB of templates, and may have at most 5 MB.',
            TemplateLimits::ofTheme(5 * 1024 * 1024 + 1),
        );
    }
}
