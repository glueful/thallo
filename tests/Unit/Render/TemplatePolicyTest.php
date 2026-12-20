<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render;

use PHPUnit\Framework\TestCase;
use Thallo\Render\RenderContextExtension;
use Thallo\Render\Templates\TemplatePolicy;
use Twig\Extension\CoreExtension;
use Twig\Extension\EscaperExtension;
use Twig\Extension\ExtensionInterface;
use Twig\Node\Node;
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

    /**
     * Every node class of the installed Twig is decided: allowed by the policy, or named here as refused.
     * Twig 3.32 began to wrap the left side of every `??` in a class of its own, which the policy did not
     * have, and so a fresh install, given the newest Twig, refused Thallo's own theme. A release that adds
     * a node class fails here until it is allowed or refused.
     */
    public function testEveryNodeClassOfTwigIsDecided(): void
    {
        $twig = dirname((string) (new \ReflectionClass(\Twig\Environment::class))->getFileName());
        $undecided = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($twig . '/Node'));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $class = 'Twig\\' . str_replace('/', '\\', substr($file->getPathname(), strlen($twig) + 1, -4));
            if (!class_exists($class)) {
                continue;
            }
            $read = new \ReflectionClass($class);
            if ($read->isAbstract() || !($class === Node::class || $read->isSubclassOf(Node::class))) {
                continue;
            }
            if (!TemplatePolicy::isAllowedNodeClass($class) && !in_array($class, self::REFUSED_NODES, true)) {
                $undecided[] = $class;
            }
        }
        sort($undecided);
        self::assertSame([], $undecided, 'Allow each in TemplatePolicy::NODE_CLASSES, or refuse it here.');
    }

    /** Refused on purpose: tags and expressions a template must not have, and Twig's own sandbox nodes. */
    private const REFUSED_NODES = [
        \Twig\Node\AutoEscapeNode::class,
        \Twig\Node\CheckSecurityCallNode::class,
        \Twig\Node\CheckSecurityNode::class,
        \Twig\Node\CheckToStringNode::class,
        \Twig\Node\DeprecatedNode::class,
        \Twig\Node\DoNode::class,
        \Twig\Node\EmbedNode::class,
        \Twig\Node\Expression\ArrowFunctionExpression::class,
        \Twig\Node\Expression\AssignNameExpression::class,
        \Twig\Node\Expression\Binary\HasEveryBinary::class,
        \Twig\Node\Expression\Binary\HasSomeBinary::class,
        \Twig\Node\Expression\Binary\MatchesBinary::class,
        \Twig\Node\Expression\Binary\ObjectDestructuringSetBinary::class,
        \Twig\Node\Expression\Binary\RangeBinary::class,
        \Twig\Node\Expression\Binary\SequenceDestructuringSetBinary::class,
        \Twig\Node\Expression\Binary\SetBinary::class,
        \Twig\Node\Expression\Filter\RawFilter::class,
        \Twig\Node\Expression\FunctionNode\EnumCasesFunction::class,
        \Twig\Node\Expression\FunctionNode\EnumFunction::class,
        \Twig\Node\Expression\FunctionNode\RenderSandboxedFunction::class,
        \Twig\Node\Expression\InlinePrint::class,
        \Twig\Node\Expression\ListExpression::class,
        \Twig\Node\Expression\MethodCallExpression::class,
        \Twig\Node\Expression\NameExpression::class,
        \Twig\Node\Expression\TempNameExpression::class,
        \Twig\Node\Expression\Test\ConstantTest::class,
        // Twig 3.32's `is true` / `is false`: a theme using them would not compile on Twig 3.31.
        'Twig\Node\Expression\Test\SameAsFalseTest',
        'Twig\Node\Expression\Test\SameAsTrueTest',
        \Twig\Node\Expression\Unary\SpreadUnary::class,
        \Twig\Node\Expression\VariadicExpression::class,
        \Twig\Node\FlushNode::class,
        \Twig\Node\SandboxNode::class,
        \Twig\Node\TypeNode::class,
        \Twig\Node\TypesNode::class,
        \Twig\Node\WithNode::class,
    ];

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
