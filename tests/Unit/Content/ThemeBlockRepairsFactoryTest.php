<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Content;

use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Thallo\Core\Content\Blocks\Theme\NoThemeBlockRepairs;
use Thallo\Core\Providers\CoreServiceProvider;

/** "Never fails the list": a repair that cannot be built is one that does nothing, not a failed request. */
final class ThemeBlockRepairsFactoryTest extends TestCase
{
    public function testWithoutTheRenderPackItDoesNothing(): void
    {
        $repairs = CoreServiceProvider::makeThemeBlockRepairs($this->container(static fn (string $id): bool => false));

        self::assertInstanceOf(NoThemeBlockRepairs::class, $repairs);
        self::assertSame('unchanged', $repairs->ifChanged()->skipped);
        self::assertSame('unchanged', $repairs->forWorkspace('tenant000001')->skipped);
        self::assertSame([], $repairs->everywhere());
        self::assertSame([], $repairs->conflicts());
        self::assertSame([], $repairs->statusEverywhere());
    }

    public function testAServiceThatCannotBeBuiltLeavesItDoingNothing(): void
    {
        $repairs = CoreServiceProvider::makeThemeBlockRepairs($this->container(static fn (string $id): bool => true));

        self::assertInstanceOf(NoThemeBlockRepairs::class, $repairs);
    }

    /** @param \Closure(string): bool $has */
    private function container(\Closure $has): ContainerInterface
    {
        return new class ($has) implements ContainerInterface {
            public function __construct(private \Closure $has)
            {
            }

            public function get(string $id): mixed
            {
                throw new \RuntimeException('Encryption key not configured.');
            }

            public function has(string $id): bool
            {
                return ($this->has)($id);
            }
        };
    }
}
