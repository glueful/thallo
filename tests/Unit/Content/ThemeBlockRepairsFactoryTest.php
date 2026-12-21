<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Content;

use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Thallo\Contracts\ThemeBlocks\RepairResult;
use Thallo\Contracts\ThemeBlocks\ThemeBlockRepairs;
use Thallo\Core\Content\Blocks\Theme\NoThemeBlockRepairs;
use Thallo\Core\Content\Blocks\Theme\ThemeBlockRepairsWhenReady;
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

        // It never throws, but it says why where somebody looks: provision, the schedule's log and the doctor.
        self::assertSame('unchanged', $repairs->ifChanged()->skipped);
        self::assertSame([], $repairs->conflicts());
        foreach ([$repairs->everywhere(), $repairs->everywhereIfChanged(), $repairs->statusEverywhere()] as $found) {
            $only = array_values($found)[0] ?? null;
            self::assertSame('failed', $only?->skipped);
            self::assertStringContainsString('Encryption key not configured.', (string) $only->error);
        }
    }

    /**
     * A console command gets the repair before provision has written the encryption key, and provision asks the
     * same one once it has.
     */
    public function testItIsBuiltAgainOnceWhatWasMissingIsThere(): void
    {
        $ready = false;
        $built = 0;
        $theme = new class implements ThemeBlockRepairs {
            public function run(bool $restoreDeleted = false, bool $dryRun = false): RepairResult
            {
                return new RepairResult('kept');
            }

            public function forWorkspace(string $workspace): RepairResult
            {
                return new RepairResult($workspace);
            }

            public function everywhere(?string $theme = null, bool $restoreDeleted = false, bool $dryRun = false): array
            {
                return ['' => new RepairResult((string) $theme)];
            }

            public function everywhereIfChanged(): array
            {
                return ['' => new RepairResult('changed')];
            }

            public function ifChanged(): RepairResult
            {
                return new RepairResult('changed');
            }

            public function conflicts(): array
            {
                return [];
            }

            public function last(): ?RepairResult
            {
                return new RepairResult('last');
            }

            public function statusEverywhere(): array
            {
                return ['This site' => new RepairResult('status')];
            }
        };
        $repairs = new ThemeBlockRepairsWhenReady(static function () use (&$ready, &$built, $theme): ThemeBlockRepairs {
            $built++;
            return $ready ? $theme : throw new \RuntimeException('Encryption key not configured.');
        });
        self::assertSame(0, $built, 'nothing is built before it is asked for');

        self::assertSame('failed', $repairs->everywhere()['']->skipped);
        self::assertNull($repairs->last());
        $ready = true;

        self::assertSame('themed', $repairs->everywhere('themed')['']->theme);
        self::assertSame('kept', $repairs->run()->theme);
        self::assertSame('one', $repairs->forWorkspace('one')->theme);
        self::assertSame('changed', $repairs->everywhereIfChanged()['']->theme);
        self::assertSame('changed', $repairs->ifChanged()->theme);
        self::assertSame('last', $repairs->last()?->theme);
        self::assertSame('status', $repairs->statusEverywhere()['This site']->theme);
        self::assertSame(3, $built, 'twice in vain, then once');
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
