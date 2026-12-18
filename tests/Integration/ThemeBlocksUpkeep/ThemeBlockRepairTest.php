<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeBlocksUpkeep;

use Thallo\Core\Tests\Integration\ThemeBlocksLive\ChangesOfTheme;
use Glueful\Cache\CacheStore;
use Glueful\Application;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\Request;
use Thallo\Contracts\Themes\UndrawnBlocks;
use Thallo\Contracts\Themes\ThemeChangeLockUnavailable;
use Thallo\Contracts\Starter\StarterBlockTypeRegistry;
use Thallo\Contracts\Starter\StarterBlockTypeDefinition;
use Thallo\Contracts\Starter\StarterBlockTypeContributor;
use Thallo\Contracts\ThemeBlocks\ThemeBlockRepairs;
use Thallo\Contracts\ThemeBlocks\ThemeBlocksOfChoice;
use Thallo\Contracts\Themes\ThemeActivationCheck;
use Thallo\Contracts\Themes\ThemeChangeLock;
use Thallo\Core\Content\Blocks\BlockTypeRepository;
use Thallo\Core\Content\Blocks\Migration\BlockMigrationRepository;
use Thallo\Core\Content\Blocks\Theme\RunThemeBlockRepairJob;
use Thallo\Core\Content\Blocks\Theme\ThemeBlockRepair;
use Thallo\Core\Content\Blocks\Theme\ThemeBlocksScheduleStep;
use Thallo\Core\Content\Http\Controllers\BlockTypeController;
use Thallo\Core\Content\Schema\Migration\MigrationOpSet;
use Thallo\Core\Settings\SettingsStore;
use Thallo\Core\Setup\Doctor\Doctor;
use Thallo\Core\Tests\Integration\ThemeReplacement\ReplacedThemes;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\CountingPdoStatement;
use Thallo\Core\Tests\Support\RecordingThemeBlockRepairs;
use Thallo\Contracts\ThemeBlocks\RepairResult;
use Thallo\Contracts\ThemeBlocks\ThemeChoicePlan;
use Thallo\Contracts\Themes\ThemeChangeBusy;
use Thallo\Render\Console\ThemeBlocksCommand;
use Thallo\Render\Themes\Store\ThemeRecords;
use Thallo\Render\Themes\Store\WaitingVersion;

/**
 * A theme that goes live with nobody pressing Save gets its blocks: from provision, the schedule, the block list
 * and the command, by the rules of a save, and never from a public request.
 */
final class ThemeBlockRepairTest extends AppTestCase
{
    use ChangesOfTheme;
    use ReplacedThemes {
        ReplacedThemes::choose insteadof ChangesOfTheme;
    }

    private const TILE = [
        'blocks/shop_tile.json' => '{"format":1,"label":"Shop tile","fields":[{"name":"title","type":"string"}]}',
        'templates/blocks/shop_tile.twig' => 'tile',
    ];

    private const CARD = [
        'blocks/news_card.json' => '{"format":1,"label":"News card","fields":[]}',
        'templates/blocks/news_card.twig' => 'card',
    ];

    protected function tearDown(): void
    {
        $this->connection()->table('scheduled_jobs')->where('name', '=', 'theme_blocks')->delete();
        $this->removeReviewedThemes();
        $this->removeThemes();
        parent::tearDown();
    }

    /** As settings had it, written by hand or by an import: nothing pressed Save. */
    private function pick(string $theme): void
    {
        $this->connection()->table('settings')->where(['key' => 'theme'])->delete();
        if ($theme !== '') {
            $this->connection()->table('settings')->insert(['key' => 'theme', 'value' => $theme]);
        }
        $this->container()->get(SettingsStore::class)->clearCache();
        $this->nextRequest();
    }

    /** @param ?string $renderTheme what RENDER_THEME names; null = as the site has it */
    private function repair(?string $renderTheme = null, ?ThemeBlocksOfChoice $choices = null): ThemeBlockRepair
    {
        $with = [];
        if ($renderTheme !== null) {
            $real = $this->container()->get(ThemeActivationCheck::class);
            $with['activation'] = new class ($real, $renderTheme) implements ThemeActivationCheck {
                public function __construct(private ThemeActivationCheck $real, private string $renderTheme)
                {
                }

                public function inEffect(string $choice): string
                {
                    return $choice === '' ? $this->renderTheme : $this->real->inEffect($choice);
                }

                public function problems(string $theme): array
                {
                    return $this->real->problems($theme);
                }
            };
        }
        if ($choices !== null) {
            $with['choices'] = $choices;
        }
        return $this->built(ThemeBlockRepair::class, $with);
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @param array<string,mixed> $with by the parameter's name
     * @return T
     */
    private function built(string $class, array $with = []): object
    {
        $arguments = [];
        foreach ((new \ReflectionMethod($class, '__construct'))->getParameters() as $parameter) {
            $type = (string) $parameter->getType()?->getName();
            $arguments[$parameter->getName()] = match (true) {
                array_key_exists($parameter->getName(), $with) => $with[$parameter->getName()],
                $this->container()->has($type) => $this->container()->get($type),
                default => $parameter->getDefaultValue(),
            };
        }
        return new $class(...$arguments);
    }

    private function job(): RunThemeBlockRepairJob
    {
        return new RunThemeBlockRepairJob([], $this->appContext());
    }

    private function has(string $slug): bool
    {
        $this->container()->get(BlockTypeRepository::class)->resetSchemaMemo();
        return $this->container()->get(BlockTypeRepository::class)->findBySlug($slug) !== null;
    }

    private function list(ThemeBlockRepairs $repairs): array
    {
        $answer = $this->built(BlockTypeController::class, ['repairs' => $repairs])->index(new Request());
        self::assertSame(200, $answer->getStatusCode(), (string) $answer->getContent());
        return array_column(json_decode((string) $answer->getContent(), true)['data']['block_types'], null, 'slug');
    }

    private function warning(ThemeBlockRepairs $repairs): array
    {
        $answer = $this->built(BlockTypeController::class, ['repairs' => $repairs])->themeWarning(new Request());
        self::assertSame(200, $answer->getStatusCode());
        return json_decode((string) $answer->getContent(), true)['data']['conflicts'];
    }

    /** @param list<string> $options */
    private function runBy(string $runner, ThemeBlockRepairs $repairs, string $theme, array $options = []): void
    {
        match ($runner) {
            'provision' => $repairs->everywhere(),
            'schedule' => $this->job()->useRepairs($repairs)->handle(),
            'block list' => $this->list($repairs),
            'command' => self::assertSame(0, (new CommandTester(
                $this->built(ThemeBlocksCommand::class, ['repairs' => $repairs]),
            ))->execute(['name' => $theme] + $options)),
        };
    }

    public static function ways(): iterable
    {
        foreach (['RENDER_THEME', 'a changed folder'] as $cause) {
            foreach (['provision', 'schedule', 'block list', 'command'] as $runner) {
                yield "{$cause}, {$runner}" => [$cause, $runner];
            }
        }
    }

    #[DataProvider('ways')]
    public function testItAddsWhatIsMissing(string $cause, string $runner): void
    {
        if ($cause === 'RENDER_THEME') {
            $theme = $this->theme(self::TILE);
            $this->pick('');
            $repairs = $this->repair($theme);
        } else {
            $theme = $this->theme();
            $this->pick($theme);
            foreach (self::TILE as $path => $contents) {
                $this->put($theme, $path, $contents); // a deploy
            }
            $repairs = $this->repair();
        }
        self::assertFalse($this->has('shop_tile'));

        $this->runBy($runner, $repairs, $theme);

        self::assertTrue($this->has('shop_tile'));
        $record = $this->connection()->table('theme_blocks')->where('slug', '=', 'shop_tile')->first();
        self::assertSame(strtolower($theme), $record['theme']);
        self::assertTrue((bool) $record['introduced']);
    }

    public function testProvisionRegistersTheTaskOnceOnASiteWithItsOwnSchedule(): void
    {
        $step = $this->container()->get(ThemeBlocksScheduleStep::class);
        self::assertSame(['theme_blocks'], $step->run()['registered']);
        $first = $this->connection()->table('scheduled_jobs')->where('name', '=', 'theme_blocks')->get();
        $step->run();
        $again = $this->connection()->table('scheduled_jobs')->where('name', '=', 'theme_blocks')->get();
        self::assertCount(1, $again);
        self::assertSame($first[0]['uuid'], $again[0]['uuid']);
        self::assertSame('*/5 * * * *', $again[0]['schedule']);
        self::assertSame(RunThemeBlockRepairJob::class, $again[0]['handler_class']);
    }

    public function testATaskThatAnOperatorSwitchedOffStaysOff(): void
    {
        $step = $this->container()->get(ThemeBlocksScheduleStep::class);
        $step->run();
        $this->connection()->table('scheduled_jobs')->where('name', '=', 'theme_blocks')
            ->update(['is_enabled' => false]);
        $step->run();
        $row = $this->connection()->table('scheduled_jobs')->where('name', '=', 'theme_blocks')->first();
        self::assertFalse((bool) $row['is_enabled']);
    }

    public function testWithoutTheSchedulersStoreProvisionSaysWhatRemains(): void
    {
        $step = $this->built(ThemeBlocksScheduleStep::class, ['schedulerStore' => false]);
        $done = $step->run();
        self::assertSame([], $done['registered']);
        self::assertSame(
            "A theme's blocks are repaired only by provision, the admin's block list and `render:theme:blocks`: "
                . "the scheduler's database store is off (SCHEDULE_DATABASE_STORE).",
            $done['skipped'],
        );
        self::assertNull($this->connection()->table('scheduled_jobs')->where('name', '=', 'theme_blocks')->first());
    }

    public function testAListWithNothingToDoCostsNoQueryMore(): void
    {
        $theme = $this->theme(self::TILE);
        $this->pick($theme);
        $repairs = $this->repair();
        $this->list($repairs); // adds the block, and remembers that it did
        $this->list($repairs); // warm

        $pdo = $this->connection()->getPDO();
        $pdo->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [CountingPdoStatement::class]);
        try {
            $before = CountingPdoStatement::$count;
            $this->list($repairs);
            $with = CountingPdoStatement::$count - $before;
            $before = CountingPdoStatement::$count;
            $this->list(new RecordingThemeBlockRepairs());
            $without = CountingPdoStatement::$count - $before;
        } finally {
            $pdo->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [\PDOStatement::class]);
        }
        self::assertSame($without, $with);
    }

    public function testAConflictWritesNothingAndWarnsUntilItIsSolved(): void
    {
        $types = $this->container()->get(BlockTypeRepository::class);
        $types->create(
            ['slug' => 'shop_tile', 'label' => 'Ours', 'schema' => [['name' => 'title', 'type' => 'number']]],
        );
        $theme = $this->theme(self::TILE + self::CARD);
        $this->pick($theme);
        $repairs = $this->repair();

        $result = $repairs->run();
        self::assertNotSame([], $result->conflicts);
        self::assertFalse($this->has('news_card'), 'all or nothing for a workspace');
        self::assertSame('number', $types->findBySlug('shop_tile')['schema'][0]['type']);

        $warning = $this->warning($repairs);
        self::assertSame('shop_tile', $warning[0]['block']);
        self::assertStringContainsString('shop_tile', $warning[0]['with']);
        self::assertNotSame('', $warning[0]['why']);
        self::assertNotSame('', $warning[0]['solve']);
        self::assertSame($warning, $this->warning($repairs), 'it stays');
        $gallery = $this->container()->get(\Thallo\Render\Themes\ThemeGallery::class);
        self::assertStringContainsString('shop_tile', $gallery->about($theme)['block_conflicts'][0]);
        self::assertArrayNotHasKey('block_conflicts', $gallery->about('default'), 'only the live theme’s card');

        // Solved: the owner deletes their block, and the theme's is added before the warning is asked again.
        $this->built(BlockTypeController::class, ['repairs' => $repairs])->destroy(new Request(), 'shop_tile');
        self::assertSame([], $this->warning($repairs));
        self::assertTrue($this->has('news_card'));
        self::assertTrue($this->has('shop_tile'));
        self::assertSame([], $this->warning($repairs));
    }

    public function testAConflictStaysThroughABusyOrFailedLookAndGoesWithTheTheme(): void
    {
        $this->container()->get(BlockTypeRepository::class)->create(
            ['slug' => 'shop_tile', 'label' => 'Ours', 'schema' => [['name' => 'title', 'type' => 'number']]],
        );
        $theme = $this->theme(self::TILE);
        $this->pick($theme);
        self::assertNotSame([], $this->repair()->run()->conflicts);

        // A look that could not finish knows nothing new: the warning, the card and the doctor keep the conflict.
        $busy = new class implements ThemeChangeLock {
            public int $calls = 0;

            public function exclusive(callable $work): mixed
            {
                throw new ThemeChangeBusy();
            }

            public function shared(callable $work): mixed
            {
                $this->calls++;
                throw new ThemeChangeBusy();
            }

            public function assertHeld(): void
            {
            }
        };
        $repairs = $this->built(ThemeBlockRepair::class, ['lock' => $busy]);
        self::assertSame('busy', $repairs->run()->skipped);
        self::assertSame('shop_tile', $this->warning($repairs)[0]['block']);
        $this->list($repairs);
        self::assertSame(1, $busy->calls, 'busy is still remembered for a minute');
        $failing = $this->built(ThemeBlockRepair::class, ['choices' => $this->failing()]);
        self::assertSame('failed', $failing->run()->skipped);
        self::assertSame('shop_tile', $this->warning($failing)[0]['block']);

        // Following its advice and choosing another theme ends the warning on the next page, with no repair.
        $this->pick('default');
        self::assertSame([], $this->warning($this->repair()));
    }

    public function testAnExtensionThatComesLaterWithItsBlockLeavesTheThemeItsOtherBlocks(): void
    {
        $theme = $this->theme(self::TILE);
        $this->pick($theme);
        $this->repair()->run();
        $before = $this->container()->get(BlockTypeRepository::class)->findBySlug('shop_tile');
        $app = self::bootAppWithConfigOverride('thallo', [])->getContainer();
        $app->get(StarterBlockTypeRegistry::class)->register(new class implements StarterBlockTypeContributor {
            public function blockTypeDefinitions(): array
            {
                return [new StarterBlockTypeDefinition(
                    'test:tile',
                    'shop_tile',
                    'Extension tile',
                    'box',
                    'Library',
                    null,
                    [['name' => 'extra', 'type' => 'string']],
                    ownsSchema: true,
                )];
            }
        });
        foreach (self::CARD as $path => $contents) {
            $this->put($theme, $path, $contents);
        }
        $result = $app->get(ThemeBlockRepairs::class)->run();
        self::assertSame([null, [], ['news_card']], [$result->skipped, $result->conflicts, $result->added]);
        self::assertTrue($this->has('news_card'));
        $this->container()->get(BlockTypeRepository::class)->resetSchemaMemo();
        self::assertSame($before, $this->container()->get(BlockTypeRepository::class)->findBySlug('shop_tile'));

        // A theme meeting the name for the first time is still refused it.
        $other = $this->theme(self::TILE);
        $check = $app->get(\Thallo\Render\Themes\Check\ThemeCheck::class)->check($this->themeDir($other), $other);
        self::assertTrue($check->partsOmitted);
    }

    public function testTheDoctorNamesAConflictEvenWhenTheCacheForgotIt(): void
    {
        $this->container()->get(BlockTypeRepository::class)
            ->create(['slug' => 'shop_tile', 'label' => 'Ours', 'schema' => [['name' => 'title', 'type' => 'number']]]);
        $this->pick($this->theme(self::TILE));
        $repairs = $this->repair();
        $repairs->run();
        self::assertSame(['This site: the live theme cannot bring shop_tile.'], $this->doctor($repairs));

        $this->container()->get(\Glueful\Cache\CacheStore::class)->clear();
        self::assertSame(['This site: the live theme cannot bring shop_tile.'], $this->doctor($repairs));
        self::assertFalse($this->has('news_card'), 'asking wrote nothing');
    }

    public function testTheDoctorNamesARepairThatCannotFinish(): void
    {
        $this->pick($this->theme(self::TILE));
        $repairs = $this->repair(choices: $this->failing());
        $repairs->run();
        self::assertSame(["This site: the live theme's blocks could not be brought: the disk is gone"], array_map(
            static fn (string $line): string => $line,
            $this->doctor($repairs, full: true),
        ));
    }

    /** @return list<string> the doctor's theme-blocks rows, up to the first full stop unless $full */
    private function doctor(ThemeBlockRepairs $repairs, bool $full = false): array
    {
        $doctor = new Doctor(
            $this->appContext()->getBasePath(),
            PHP_VERSION,
            get_loaded_extensions(),
            themeBlockRepairs: $repairs->statusEverywhere(...),
        );
        $rows = [];
        foreach ($doctor->preflight() as $check) {
            if ($check->name === 'theme-blocks') {
                $rows[] = $full ? $check->message : substr($check->message, 0, (int) strpos($check->message, '.') + 1);
            }
        }
        return $rows;
    }

    /** Its digest and plan as a real theme's, until it plans: then it fails, and counts how often it was asked. */
    private function failing(): ThemeBlocksOfChoice
    {
        return new class ($this->container()->get(ThemeBlocksOfChoice::class)) implements ThemeBlocksOfChoice {
            public int $plans = 0;

            public function __construct(private ThemeBlocksOfChoice $real)
            {
            }

            public function concerns(string $theme): bool
            {
                return true;
            }

            public function plan(string $theme, bool $restoreDeclined = true): ThemeChoicePlan
            {
                $this->plans++;
                throw new \RuntimeException('the disk is gone');
            }

            public function write(ThemeChoicePlan $plan): void
            {
                throw new \RuntimeException('the disk is gone');
            }

            public function digest(string $theme): string
            {
                return $this->real->digest($theme);
            }
        };
    }

    public function testARepairThatCannotFinishIsNotTriedOnEveryPage(): void
    {
        $this->pick($this->theme(self::TILE));
        $choices = $this->failing();
        $repairs = $this->repair(choices: $choices);
        $this->list($repairs);
        $this->list($repairs);
        $this->warning($repairs);
        self::assertSame(1, $choices->plans, 'remembered for a minute');

        $record = $this->container()->get(\Glueful\Cache\CacheStore::class);
        $key = (new \ReflectionMethod($repairs, 'key'))->invoke($repairs);
        $record->set($key, ['retry_at' => time() - 1] + $record->get($key), 3600);
        $this->list($repairs);
        self::assertSame(2, $choices->plans, 'and tried again after it');
    }

    public function testTheScheduleOnlyLooksAgainWhenSomethingChangedOrAnHourHasPassed(): void
    {
        $theme = $this->theme(self::TILE);
        $this->pick($theme);
        $choices = new class ($this->container()->get(ThemeBlocksOfChoice::class)) implements ThemeBlocksOfChoice {
            public int $plans = 0;

            public function __construct(private ThemeBlocksOfChoice $real)
            {
            }

            public function concerns(string $theme): bool
            {
                return $this->real->concerns($theme);
            }

            public function plan(string $theme, bool $restoreDeclined = true): ThemeChoicePlan
            {
                $this->plans++;
                return $this->real->plan($theme, $restoreDeclined);
            }

            public function write(ThemeChoicePlan $plan): void
            {
                $this->real->write($plan);
            }

            public function digest(string $theme): string
            {
                return $this->real->digest($theme);
            }
        };
        $repairs = $this->built(ThemeBlockRepair::class, ['choices' => $choices]);
        $this->job()->useRepairs($repairs)->handle();
        self::assertTrue($this->has('shop_tile'));
        self::assertSame(1, $choices->plans);
        $this->job()->useRepairs($repairs)->handle();
        self::assertSame(1, $choices->plans, 'nothing changed: no whole check of the theme every five minutes');

        // The tables stay the truth: once an hour it looks again whatever the record says.
        $key = (fn (): string => $this->key())->call($repairs);
        $cache = $this->container()->get(CacheStore::class);
        $cache->set($key, ['looked_at' => time() - 3601] + $cache->get($key), 3600);
        $this->job()->useRepairs($repairs)->handle();
        self::assertSame(2, $choices->plans);
    }

    public function testTheWarningNeverRepairs(): void
    {
        $this->pick($this->theme(self::TILE));
        self::assertSame([], $this->warning($this->repair()));
        self::assertFalse($this->has('shop_tile'));
    }

    public function testASaveWhileTheRepairWaitsIsWhatItRepairs(): void
    {
        $first = $this->theme(self::TILE);
        $second = $this->theme(self::CARD);
        $this->pick($first);
        $settings = $this->container()->get(SettingsStore::class);
        self::assertSame($first, $settings->get('theme'), 'read before the wait');
        // While the repair waits for the lock, an owner's save of another theme finishes.
        $real = $this->container()->get(ThemeChangeLock::class);
        $meanwhile = new class ($real, fn () => $this->connection()->table('settings')
            ->where(['key' => 'theme'])->update(['value' => $second])) implements ThemeChangeLock {
            public function __construct(private ThemeChangeLock $real, private \Closure $save)
            {
            }

            public function exclusive(callable $work): mixed
            {
                return $this->real->exclusive($work);
            }

            public function shared(callable $work): mixed
            {
                ($this->save)();
                return $this->real->shared($work);
            }

            public function assertHeld(): void
            {
                $this->real->assertHeld();
            }
        };
        $result = $this->built(ThemeBlockRepair::class, ['lock' => $meanwhile])->run();

        self::assertSame($second, $result->theme);
        self::assertTrue($this->has('news_card'));
        self::assertFalse($this->has('shop_tile'), 'the theme it waited out is not repaired');
    }

    public function testABusyLockIsRememberedAndNeverFailsTheList(): void
    {
        $this->pick($this->theme(self::TILE));
        $calls = 0;
        $busy = new class ($calls) implements ThemeChangeLock {
            public function __construct(public int &$calls)
            {
            }

            public function exclusive(callable $work): mixed
            {
                throw new ThemeChangeBusy();
            }

            public function shared(callable $work): mixed
            {
                $this->calls++;
                throw new ThemeChangeBusy();
            }

            public function assertHeld(): void
            {
            }
        };
        $repairs = $this->built(ThemeBlockRepair::class, ['lock' => $busy]);
        self::assertSame('busy', $repairs->run()->skipped);
        $this->list($repairs);
        self::assertSame(1, $calls, 'busy is remembered for a minute');
        self::assertFalse($this->has('shop_tile'));
    }

    public function testALockThatIsNeverThereIsNamedAndACommandThatCouldNotFinishFails(): void
    {
        $theme = $this->theme(self::TILE);
        $this->pick($theme);
        $lock = new class implements ThemeChangeLock {
            public ?\Throwable $throw = null;

            public function exclusive(callable $work): mixed
            {
                throw $this->throw;
            }

            public function shared(callable $work): mixed
            {
                throw $this->throw;
            }

            public function assertHeld(): void
            {
            }
        };
        $lock->throw = new ThemeChangeLockUnavailable();
        $repairs = $this->built(ThemeBlockRepair::class, ['lock' => $lock]);
        $result = $repairs->run();
        self::assertSame('failed', $result->skipped, 'not "busy": the doctor names it');
        self::assertStringContainsString('two database connections', (string) $result->error);
        self::assertStringContainsString('two database connections', implode(' ', $this->doctor($repairs, true)));

        // A deploy script must not take "busy" for done.
        $lock->throw = new ThemeChangeBusy();
        $command = new CommandTester($this->built(ThemeBlocksCommand::class, ['repairs' => $repairs]));
        self::assertSame(1, $command->execute(['name' => $theme]));
        self::assertStringContainsString('Try again', $command->getDisplay());
    }

    public function testTheDoctorNamesEveryWorkspaceAndNeverFailsOnTheList(): void
    {
        $this->pick($this->theme(self::TILE));
        $workspaces = new class implements UndrawnBlocks {
            public bool $fail = false;

            public function workspaces(): array
            {
                if ($this->fail) {
                    throw new \RuntimeException('the list is gone');
                }
                return [
                    ['uuid' => '', 'name' => 'Shop', 'active' => true],
                    ['uuid' => '', 'name' => 'Shop', 'active' => true],
                ];
            }

            public function among(string $workspace, array $slugs): ?array
            {
                return [];
            }
        };
        $repairs = $this->built(ThemeBlockRepair::class, ['workspaces' => $workspaces]);
        self::assertCount(2, $repairs->statusEverywhere(), 'two workspaces of one name are two rows');
        $workspaces->fail = true;
        self::assertSame('failed', array_values($repairs->statusEverywhere())[0]->skipped);
    }

    public function testItNeverFailsTheListADeployOrAPage(): void
    {
        $theme = $this->theme(self::TILE);
        $this->pick($theme);
        $broken = new class implements ThemeBlocksOfChoice {
            public function concerns(string $theme): bool
            {
                throw new \RuntimeException('the disk is gone');
            }

            public function plan(
                string $theme,
                bool $restoreDeclined = true,
            ): \Thallo\Contracts\ThemeBlocks\ThemeChoicePlan {
                throw new \RuntimeException('the disk is gone');
            }

            public function write(\Thallo\Contracts\ThemeBlocks\ThemeChoicePlan $plan): void
            {
                throw new \RuntimeException('the disk is gone');
            }

            public function digest(string $theme): string
            {
                throw new \RuntimeException('the disk is gone');
            }
        };
        $repairs = $this->repair(choices: $broken);
        $this->list($repairs); // 200, whatever the repair met
        $repairs->everywhere();
        $this->job()->useRepairs($repairs)->handle();
        self::assertSame('failed', $repairs->run()->skipped);
    }

    public function testItDoesNotBringBackADeletedBlockOrAMigratedField(): void
    {
        $name = $this->installed(self::TILE)->name;
        $this->goLive($name);
        self::assertTrue($this->has('shop_tile'));
        $controller = $this->container()->get(BlockTypeController::class);
        self::assertSame(200, $controller->destroy(new Request(), 'shop_tile')->getStatusCode());
        $repairs = $this->repair();

        $repairs->run();
        self::assertFalse($this->has('shop_tile'));
        $plan = $repairs->run(restoreDeleted: true, dryRun: true);
        self::assertSame(['shop_tile'], $plan->added);
        self::assertFalse($this->has('shop_tile'), 'a dry run writes nothing');
        $repairs->run(restoreDeleted: true);
        self::assertTrue($this->has('shop_tile'));

        // The owner migrates the field away to make room: the repair does not bring it back.
        $types = $this->container()->get(BlockTypeRepository::class);
        $row = $types->findBySlug('shop_tile');
        $migrations = $this->container()->get(BlockMigrationRepository::class);
        $uuid = $migrations->recordAndFlip(
            (string) $row['uuid'],
            MigrationOpSet::fromArray([['op' => 'delete', 'name' => 'title']]),
            [],
            0,
            null,
        );
        $migrations->finish($uuid, 'completed');
        $this->connection()->table('theme_blocks')->where('slug', '=', 'shop_tile')
            ->update(['applied_at' => '2000-01-01 00:00:00']);
        $repairs->run();
        $repairs->run(dryRun: true);
        $types->resetSchemaMemo();
        self::assertSame([], $types->findBySlug('shop_tile')['schema']);
    }

    public function testItWaitsForARunningMigration(): void
    {
        $theme = $this->theme(self::TILE);
        $this->pick($theme);
        $repairs = $this->repair();
        $repairs->run();
        $types = $this->container()->get(BlockTypeRepository::class);
        $row = $types->findBySlug('shop_tile');
        $this->container()->get(BlockMigrationRepository::class)->recordAndFlip(
            (string) $row['uuid'],
            MigrationOpSet::fromArray([['op' => 'delete', 'name' => 'title']]),
            [],
            1,
            null,
        );
        $this->put($theme, 'blocks/shop_tile.json', '{"format":1,"label":"Shop tile","fields":['
            . '{"name":"title","type":"string"},{"name":"price","type":"string"}]}');
        $result = $repairs->run();
        self::assertTrue($result->waiting);
        self::assertSame([], $result->conflicts, 'waiting is not a conflict to warn about');
        $types->resetSchemaMemo();
        self::assertSame([], $types->findBySlug('shop_tile')['schema']);

        // A migration that failed is waited for too, until the owner finishes it.
        $this->connection()->table('block_type_migrations')->where('block_type_uuid', '=', (string) $row['uuid'])
            ->update(['status' => 'failed']);
        self::assertTrue($repairs->run()->waiting);
        self::assertSame(
            ["This site: the live theme's blocks wait for a block migration that runs or has failed."],
            $this->doctor($repairs),
        );
    }

    public function testAPublicRequestNeverRepairs(): void
    {
        $theme = $this->theme(self::TILE);
        $this->pick($theme);
        (new Application($this->appContext()))->handle(Request::create('/'));
        (new Application($this->appContext()))->handle(Request::create('/no-such-page'));
        self::assertFalse($this->has('shop_tile'));
    }

    public function testTheScheduleSettlesAWaitingVersion(): void
    {
        $old = $this->installed();
        $next = $old->replacedBy($this->version($old->name));
        $records = new ThemeRecords($this->themesDir());
        $note = WaitingVersion::fromRecord($next, true);
        $records->note(new WaitingVersion($old->name, $next->current, $next->revision, $note->id, true, time() - 60));
        self::assertNotNull($records->waiting($old->name));

        $this->job()->handle();

        self::assertNull($records->waiting($old->name), 'never confirmed: the note goes');
        self::assertEquals($old, $records->read($old->name));
    }

    public function testTheCommandShowsThePlanWithDryRun(): void
    {
        $theme = $this->theme(self::TILE);
        $this->pick($theme);
        $tester = new CommandTester($this->built(ThemeBlocksCommand::class, ['repairs' => $this->repair()]));
        self::assertSame(0, $tester->execute(['name' => $theme, '--dry-run' => true]));
        self::assertStringContainsString('shop_tile', $tester->getDisplay());
        self::assertFalse($this->has('shop_tile'));
    }

    private function goLive(string $name): void
    {
        $answer = $this->save(['theme' => $name]);
        self::assertSame(200, $answer->getStatusCode(), (string) $answer->getContent());
    }

    /** Keeps the lock type in use for the static analysis of the trait. */
    private function lock(): ThemeChangeLock
    {
        return $this->container()->get(ThemeChangeLock::class);
    }
}
