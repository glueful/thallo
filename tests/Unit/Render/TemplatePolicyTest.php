<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render;

use PHPUnit\Framework\TestCase;
use Thallo\Render\RenderContextExtension;
use Thallo\Render\Templates\TemplatePolicy;
use Twig\Extension\CoreExtension;
use Twig\Extension\EscaperExtension;
use Twig\Extension\ExtensionInterface;
use Twig\TwigFilter;
use Twig\TwigFunction;
use Twig\TwigTest;

/**
 * A template edited in the admin, or in an uploaded theme, gives no function to call. Every word it
 * may use is read here, so one that a later Twig or Thallo lets take a callable fails this test until
 * the policy says so.
 */
final class TemplatePolicyTest extends TestCase
{
    public function testEveryAllowedWordThatTakesACallableIsKnown(): void
    {
        $words = self::words();
        $take = static fn (string $kind, array $allowed): array => array_values(array_filter(
            $allowed,
            static fn (string $name): bool => isset($words[$kind][$name]) && self::takesACallable($words[$kind][$name]),
        ));

        self::assertSame(TemplatePolicy::FILTERS_WITHOUT_ARGUMENT, $take('filters', TemplatePolicy::FILTERS));
        self::assertSame([], $take('functions', TemplatePolicy::FUNCTIONS));
        self::assertSame([], $take('tests', TemplatePolicy::TESTS));
    }

    public function testEveryAllowedWordIsRead(): void
    {
        $words = self::words();
        self::assertSame([], array_diff(TemplatePolicy::FILTERS, array_keys($words['filters'])));
        self::assertSame([], array_diff(TemplatePolicy::FUNCTIONS, array_keys($words['functions'])));
        self::assertSame([], array_diff(TemplatePolicy::TESTS, array_keys($words['tests'])));
    }

    /** How a callable is recognised, tried on the filters of Twig that are known to take one. */
    public function testWhatTakesACallableIsRecognised(): void
    {
        $filters = self::words()['filters'];
        $found = array_keys(array_filter($filters, self::takesACallable(...)));
        sort($found);
        self::assertSame(['filter', 'find', 'invoke', 'map', 'reduce', 'sort'], $found);
    }

    /** @return array<'filters'|'functions'|'tests', array<string, TwigFilter|TwigFunction|TwigTest>> */
    private static function words(): array
    {
        $thallo = (new \ReflectionClass(RenderContextExtension::class))->newInstanceWithoutConstructor();
        $words = ['filters' => [], 'functions' => [], 'tests' => []];
        foreach ([new CoreExtension(), new EscaperExtension(), $thallo] as $extension) {
            /** @var ExtensionInterface $extension */
            foreach (
                [
                    'filters' => $extension->getFilters(),
                    'functions' => $extension->getFunctions(),
                    'tests' => $extension->getTests(),
                ] as $kind => $list
            ) {
                foreach ($list as $word) {
                    $words[$kind][$word->getName()] = $word;
                }
            }
        }
        return $words;
    }

    /**
     * A parameter says it in its type or, as Twig's own do, in the comment above the method. A word
     * without a PHP function is compiled by a node class, which the policy allows by itself.
     */
    private static function takesACallable(TwigFilter|TwigFunction|TwigTest $word): bool
    {
        $callable = $word->getCallable();
        if ($callable === null) {
            return false;
        }
        $function = is_array($callable)
            ? new \ReflectionMethod($callable[0], $callable[1])
            : new \ReflectionFunction($callable);
        foreach ($function->getParameters() as $parameter) {
            $written = preg_match(
                '/@param\s+(\S+)\s+(?:\.\.\.)?\$' . preg_quote($parameter->getName(), '/') . '\b/',
                (string) $function->getDocComment(),
                $m,
            ) === 1 ? $m[1] : '';
            if (preg_match('/\b(?:callable|Closure)\b/i', $parameter->getType() . ' ' . $written) === 1) {
                return true;
            }
        }
        return false;
    }
}
